# Read-only inventory. Uses the Windows identity of the calling service.
$ErrorActionPreference = 'Stop'
[Console]::InputEncoding = [System.Text.UTF8Encoding]::new($false)
[Console]::OutputEncoding = [System.Text.UTF8Encoding]::new($false)
try {
    Import-Module ActiveDirectory -ErrorAction Stop
    $cfg = [Console]::In.ReadToEnd() | ConvertFrom-Json
    $root = Get-ADRootDSE -Server $cfg.server
    if ($root.defaultNamingContext -ne $cfg.domain_dn) { throw 'Unexpected domain' }
    $studentRoot = Get-ADOrganizationalUnit -Identity $cfg.student_ou -Server $cfg.server
    $groupRoot = Get-ADOrganizationalUnit -Identity $cfg.group_ou -Server $cfg.server
    if ($cfg.connection_only) {
        $policy = Get-ADDefaultDomainPasswordPolicy -Server $cfg.server
        @{connected=$true;domain=[string]$root.defaultNamingContext;student_ou=$studentRoot.DistinguishedName;group_ou=$groupRoot.DistinguishedName;min_length=$policy.MinPasswordLength;complexity=[bool]$policy.ComplexityEnabled} | ConvertTo-Json -Compress
        exit 0
    }
    $users = @(Get-ADUser -Filter * -SearchBase $studentRoot.DistinguishedName -SearchScope Subtree -Server $cfg.server -Properties memberOf,Enabled,UserPrincipalName,title,department,company,description | ForEach-Object {
        @{sam=$_.SamAccountName;upn=$_.UserPrincipalName;title=$_.Title;department=$_.Department;company=$_.Company;description=$_.Description;dn=$_.DistinguishedName;enabled=[bool]$_.Enabled;groups=@($_.memberOf | Where-Object { $_ })}
    })
    $ous = @(Get-ADOrganizationalUnit -Filter * -SearchBase $studentRoot.DistinguishedName -SearchScope Subtree -Server $cfg.server | ForEach-Object {$_.DistinguishedName})
    $groups = @(Get-ADGroup -Filter * -SearchBase $groupRoot.DistinguishedName -SearchScope Subtree -Server $cfg.server -Properties memberOf | ForEach-Object {@{name=$_.Name;dn=$_.DistinguishedName;category=[string]$_.GroupCategory;parents=@($_.memberOf | Where-Object { $_ })}})
    @{users=$users;ous=$ous;groups=$groups} | ConvertTo-Json -Depth 6 -Compress
} catch {
    [Console]::Error.WriteLine('AD inventory failed.')
    exit 1
}
