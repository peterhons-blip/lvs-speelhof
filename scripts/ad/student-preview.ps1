# Read-only inventory. Uses the Windows identity of the calling service.
$ErrorActionPreference = 'Stop'
[Console]::InputEncoding = [System.Text.UTF8Encoding]::new($false)
[Console]::OutputEncoding = [System.Text.UTF8Encoding]::new($false)
try {
    Import-Module ActiveDirectory -ErrorAction Stop
    $cfg = [Console]::In.ReadToEnd() | ConvertFrom-Json
    $auth=@{}
    if ($cfg.credential_user) {
        $auth.Credential=[System.Management.Automation.PSCredential]::new([string]$cfg.credential_user,(ConvertTo-SecureString $cfg.credential_password -AsPlainText -Force))
    }
    $root = Get-ADRootDSE -Server $cfg.server @auth
    if ($root.defaultNamingContext -ne $cfg.domain_dn) { throw 'Unexpected domain' }
    $studentRoot = Get-ADOrganizationalUnit -Identity $cfg.student_ou -Server $cfg.server @auth
    $groupRoot = Get-ADOrganizationalUnit -Identity $cfg.group_ou -Server $cfg.server @auth
    $searchBases = @($root.defaultNamingContext)
    if ($cfg.campus_scoped) {
        $searchBases = @()
        foreach ($year in $cfg.years) {
            if ([int]$year -lt 1 -or [int]$year -gt 7) { throw 'Invalid year' }
            $branch = Get-ADOrganizationalUnit -Identity ("OU=" + $year + "de," + $studentRoot.DistinguishedName) -Server $cfg.server @auth
            $searchBases += $branch.DistinguishedName
        }
        if ($searchBases.Count -eq 0) { throw 'No campus branches' }
    }
    if ($cfg.connection_only) {
        $policy = Get-ADDefaultDomainPasswordPolicy -Server $cfg.server @auth
        @{connected=$true;identity=$(if ($cfg.credential_user) {$cfg.credential_user} else {[Security.Principal.WindowsIdentity]::GetCurrent().Name});domain=[string]$root.defaultNamingContext;student_ou=$studentRoot.DistinguishedName;group_ou=$groupRoot.DistinguishedName;min_length=$policy.MinPasswordLength;complexity=[bool]$policy.ComplexityEnabled} | ConvertTo-Json -Compress
        exit 0
    }
    $users = @(foreach ($searchBase in $searchBases) { Get-ADUser -Filter * -SearchBase $searchBase -SearchScope Subtree -Server $cfg.server @auth -Properties memberOf,Enabled,UserPrincipalName,title,department,company,description,GivenName,Surname,DisplayName,pwdLastSet,PasswordNeverExpires,whenCreated,lastLogonTimestamp | ForEach-Object {
        @{guid=[string]$_.ObjectGUID;name=$_.Name;first=$_.GivenName;last=$_.Surname;display=$_.DisplayName;sam=$_.SamAccountName;upn=$_.UserPrincipalName;title=$_.Title;department=$_.Department;company=$_.Company;description=$_.Description;dn=$_.DistinguishedName;enabled=[bool]$_.Enabled;pwd_last_set=[string]$_.pwdLastSet;never_expires=[bool]$_.PasswordNeverExpires;created=[string]$(if ($_.whenCreated) {([datetime]$_.whenCreated).ToString('yyyy-MM-dd')} else {''});last_logon=[string]$(if ($_.lastLogonTimestamp -gt 0) {[DateTime]::FromFileTimeUtc([long]$_.lastLogonTimestamp).ToString('yyyy-MM-dd')} else {''});groups=@($_.memberOf | Where-Object { $_ })}
    }})

    if ($cfg.campus_scoped) {
        $ous = @(foreach ($base in $searchBases) { Get-ADOrganizationalUnit -Filter * -SearchBase $base -SearchScope Subtree -Server $cfg.server @auth | ForEach-Object {$_.DistinguishedName} })
        # A campus-specific archive may not exist yet; never fall back to a shared archive.
        $archive = Get-ADOrganizationalUnit -Filter * -SearchBase $studentRoot.DistinguishedName -SearchScope Subtree -Server $cfg.server @auth | Where-Object { $_.DistinguishedName -eq $cfg.archive_ou }
        if ($archive) {
            $users += @(Get-ADUser -Filter * -SearchBase $archive.DistinguishedName -SearchScope OneLevel -Server $cfg.server @auth -Properties memberOf,Enabled,UserPrincipalName,GivenName,Surname,DisplayName,whenCreated,lastLogonTimestamp | ForEach-Object {
                @{guid=[string]$_.ObjectGUID;name=$_.Name;first=$_.GivenName;last=$_.Surname;display=$_.DisplayName;sam=$_.SamAccountName;upn=$_.UserPrincipalName;dn=$_.DistinguishedName;enabled=[bool]$_.Enabled;groups=@($_.memberOf | Where-Object { $_ })}
            })
        }
    } else {
        $ous = @(Get-ADOrganizationalUnit -Filter * -SearchBase $studentRoot.DistinguishedName -SearchScope Subtree -Server $cfg.server @auth | ForEach-Object {$_.DistinguishedName})
    }
    $groups = @(Get-ADGroup -Filter * -SearchBase $groupRoot.DistinguishedName -SearchScope Subtree -Server $cfg.server @auth -Properties memberOf | ForEach-Object {@{name=$_.Name;dn=$_.DistinguishedName;category=[string]$_.GroupCategory;parents=@($_.memberOf | Where-Object { $_ })}})
    @{users=$users;ous=$ous;groups=$groups} | ConvertTo-Json -Depth 6 -Compress
} catch {
    [Console]::Error.WriteLine('AD inventory failed.')
    exit 1
}
