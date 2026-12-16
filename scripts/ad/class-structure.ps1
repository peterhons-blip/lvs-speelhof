# Explicitly approved creation only. Never delete or rename.
$ErrorActionPreference='Stop'
[Console]::InputEncoding=[System.Text.UTF8Encoding]::new($false)
[Console]::OutputEncoding=[System.Text.UTF8Encoding]::new($false)
$stage='inventory'
$done=@()
try {
    Import-Module ActiveDirectory
    $c=[Console]::In.ReadToEnd() | ConvertFrom-Json
    $auth=@{Server=$c.server;Credential=[System.Management.Automation.PSCredential]::new([string]$c.credential_user,(ConvertTo-SecureString $c.credential_password -AsPlainText -Force))}
    $root=Get-ADRootDSE @auth
    if ($root.defaultNamingContext -ne $c.domain_dn) { throw 'domain' }
    $students=(Get-ADOrganizationalUnit -Identity $c.student_ou @auth).DistinguishedName
    $groups=(Get-ADOrganizationalUnit -Identity $c.group_ou @auth).DistinguishedName
    $ous=@(Get-ADOrganizationalUnit -Filter * -SearchBase $students @auth | ForEach-Object {$_.DistinguishedName})
    $allGroups=@(Get-ADGroup -Filter * -SearchBase $c.domain_dn @auth)
    $plan=@()
    $blocked=@()
    foreach ($t in $c.targets) {
        $name=[string]$t.class
        if ($t.year -notin @($c.years) -or $t.year -notin @(1,2,3,4,5,6,7) -or $name -notmatch '^[1-7][\p{L}\p{N} ._-]+$' -or $name.Substring(0,1) -ne [string]$t.year) { throw 'scope' }
        $parent='OU='+$t.year+'de,'+$students
        $dn='OU='+$name+','+$parent
        if ($ous -notcontains $parent) { $blocked+=@{class=$name;reason='Leerjaar-OU ontbreekt'};continue }
        $matches=@($allGroups | Where-Object { $_.Name -eq $name -or $_.SamAccountName -eq $name })
        if ($matches.Count -gt 1 -or ($matches.Count -eq 1 -and ($matches[0].GroupCategory -ne 'Security' -or $matches[0].Name -ne $name -or !$matches[0].DistinguishedName.EndsWith(','+$groups,[StringComparison]::OrdinalIgnoreCase)))) {
            $blocked+=@{class=$name;reason='Groepsconflict of groep buiten bereik'};continue
        }
        if ($ous -notcontains $dn) { $plan+=@{kind='ou';class=$name;path=$parent} }
        if ($matches.Count -eq 0) { $plan+=@{kind='group';class=$name;path=$groups} }
    }
    $signature=(@($c.domain_dn,$c.server,$students,$groups)+@($plan | ForEach-Object { $_.kind+'|'+$_.class+'|'+$_.path })) -join [Environment]::NewLine
    $sha=[Security.Cryptography.SHA256]::Create()
    $hash=[BitConverter]::ToString($sha.ComputeHash([Text.Encoding]::UTF8.GetBytes($signature))).Replace('-','')
    if (!$c.apply) { @{status='preview';hash=$hash;plan=$plan;blocked=$blocked} | ConvertTo-Json -Depth 5 -Compress;exit 0 }
    if ($c.expected -ne $hash -or $plan.Count -gt 50) { throw 'stale or excessive plan' }
    foreach ($item in $plan) {
        $stage=$item.kind
        if ($item.kind -eq 'ou') {
            $created=New-ADOrganizationalUnit -Name $item.class -Path $item.path -ProtectedFromAccidentalDeletion $true -PassThru @auth
            $null=Get-ADOrganizationalUnit -Identity $created.ObjectGUID @auth
        } else {
            $created=New-ADGroup -Name $item.class -SamAccountName $item.class -GroupScope Global -GroupCategory Security -Path $item.path -PassThru @auth
            $null=Get-ADGroup -Identity $created.ObjectGUID @auth
        }
        $done+=$item
    }
    @{status='success';done=$done} | ConvertTo-Json -Depth 5 -Compress
} catch {
    @{status='failed';stage=$stage;done=$done;error_type=$_.Exception.GetType().Name;category=[string]$_.CategoryInfo.Category} | ConvertTo-Json -Depth 5 -Compress
    exit 1
}
