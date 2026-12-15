# Disable only an explicitly linked, enabled Speelhof student. Never move or delete.
$ErrorActionPreference='Stop'
[Console]::InputEncoding=[System.Text.UTF8Encoding]::new($false)
[Console]::OutputEncoding=[System.Text.UTF8Encoding]::new($false)
$stage='preflight'
try {
    Import-Module ActiveDirectory
    $c=[Console]::In.ReadToEnd() | ConvertFrom-Json
    $auth=@{Credential=[System.Management.Automation.PSCredential]::new([string]$c.credential_user,(ConvertTo-SecureString $c.credential_password -AsPlainText -Force))}
    $server=$c.server
    if ((Get-ADRootDSE -Server $server @auth).defaultNamingContext -ne $c.domain_dn) { throw 'domain' }
    $root=(Get-ADOrganizationalUnit -Identity $c.student_ou -Server $server @auth).DistinguishedName
    $u=Get-ADUser -Identity ([guid]$c.guid) -Server $server @auth -Properties UserPrincipalName
    $inScope=$false
    foreach($year in $c.years) {
        if ($year -in @(3,4,5,6,7) -and $u.DistinguishedName.EndsWith(",OU="+$year+"de,"+$root,[StringComparison]::OrdinalIgnoreCase)) { $inScope=$true }
    }
    if (!$inScope -or !$u.Enabled) { throw 'scope or disabled' }
    $sam=[string]$c.username;$upn=[string]$c.upn
    $matches=@(Get-ADUser -Filter {SamAccountName -eq $sam -or UserPrincipalName -eq $upn} -SearchBase $c.domain_dn -Server $server @auth)
    if ($matches.Count -ne 1 -or $matches[0].ObjectGUID -ne $u.ObjectGUID) { throw 'identity' }
    $stage='disable'
    Disable-ADAccount -Identity $u.ObjectGUID -Server $server @auth -Confirm:$false
    $stage='verify'
    $final=Get-ADUser -Identity $u.ObjectGUID -Server $server @auth
    if ($final.Enabled) { throw 'verify' }
    @{status='success';stage=$stage}|ConvertTo-Json -Compress
} catch {
    @{status='failed';stage=$stage;error_type=$_.Exception.GetType().Name}|ConvertTo-Json -Compress
    exit 1
}
