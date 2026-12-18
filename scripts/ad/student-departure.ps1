# Archive or explicitly delete a verified, disabled, archived student within the configured school.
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
    if ($c.expected_dn -and ($u.DistinguishedName -ne $c.expected_dn -or $u.SamAccountName -ne $c.username -or $u.UserPrincipalName -ne $c.upn)) { throw 'identity changed' }
    $inScope=$false
    foreach($year in $c.years) {
        if ($year -in @(1,2,3,4,5,6,7) -and $u.DistinguishedName.EndsWith(",OU="+$year+"de,"+$root,[StringComparison]::OrdinalIgnoreCase)) { $inScope=$true }
    }
    if ($c.operation -ne 'delete' -and !$inScope) { throw 'scope' }
    $sam=[string]$c.username;$upn=[string]$c.upn
    $matches=@(Get-ADUser -Filter {SamAccountName -eq $sam -or UserPrincipalName -eq $upn} -SearchBase $c.domain_dn -Server $server @auth)
    if ($matches.Count -ne 1 -or $matches[0].ObjectGUID -ne $u.ObjectGUID) { throw 'identity' }
    $archive=Get-ADOrganizationalUnit -Identity $c.archive_ou -Server $server @auth
    if ($c.operation -eq 'delete') {
        if ($u.Enabled -or !$u.DistinguishedName.EndsWith(","+$archive.DistinguishedName,[StringComparison]::OrdinalIgnoreCase)) { throw 'not disabled and archived' }
        $stage='delete'
        Remove-ADUser -Identity $u.ObjectGUID -Server $server @auth -Confirm:$false
        $stage='verify'
        try { $null=Get-ADUser -Identity $u.ObjectGUID -Server $server @auth; throw 'still present' }
        catch [Microsoft.ActiveDirectory.Management.ADIdentityNotFoundException] {}
        @{status='success';stage=$stage}|ConvertTo-Json -Compress
        exit 0
    }
    if ($c.operation -ne 'archive') { throw 'operation' }
    $classGroups=@()
    foreach($groupDn in @( (Get-ADUser -Identity $u.ObjectGUID -Server $server @auth -Properties MemberOf).MemberOf )) {
        $g=Get-ADGroup -Identity $groupDn -Server $server @auth
        if ($g.DistinguishedName.EndsWith(","+$c.group_ou,[StringComparison]::OrdinalIgnoreCase) -and $g.Name -in @($c.known_groups) -and $g.GroupCategory -eq 'Security') { $classGroups+= $g }
    }
    $stage='disable'
    Disable-ADAccount -Identity $u.ObjectGUID -Server $server @auth -Confirm:$false
    $stage='remove class groups'
    foreach($g in $classGroups) { Remove-ADGroupMember -Identity $g.ObjectGUID -Members $u.ObjectGUID -Server $server @auth -Confirm:$false }
    $stage='archive'
    Move-ADObject -Identity $u.ObjectGUID -TargetPath $archive.DistinguishedName -Server $server @auth
    $stage='verify'
    $final=Get-ADUser -Identity $u.ObjectGUID -Server $server @auth
    if ($final.Enabled -or !$final.DistinguishedName.EndsWith(","+$archive.DistinguishedName,[StringComparison]::OrdinalIgnoreCase)) { throw 'verify' }
    $remaining=@((Get-ADUser -Identity $u.ObjectGUID -Server $server @auth -Properties MemberOf).MemberOf)
    foreach($g in $classGroups) { if ($remaining -contains $g.DistinguishedName) { throw 'group verify' } }
    @{status='success';stage=$stage;was_enabled=($u.Enabled -eq $true);object_guid=[string]$final.ObjectGUID}|ConvertTo-Json -Compress
} catch {
    @{status='failed';stage=$stage;error_type=$_.Exception.GetType().Name}|ConvertTo-Json -Compress
    exit 1
}
