# Tests the real reset script against a synthetic AD module. No network or AD writes.
$ErrorActionPreference='Stop'
$root=Join-Path ([System.IO.Path]::GetTempPath()) ('lvs-ad-test-'+[guid]::NewGuid())
$moduleDir=Join-Path $root 'ActiveDirectory'
New-Item -ItemType Directory -Path $moduleDir -Force | Out-Null
$oldModulePath=$env:PSModulePath
$env:PSModulePath=$root+[IO.Path]::PathSeparator+$oldModulePath
$env:LVS_AD_TEST_MARKER=Join-Path $root 'write.txt'
$exe=(Get-Process -Id $PID).Path
$script=Join-Path $PSScriptRoot '../../scripts/ad/student-manual.ps1'
@'
function Get-ADRootDSE { param($Server) @{defaultNamingContext='DC=test,DC=invalid'} }
function Get-ADOrganizationalUnit { param($Identity,$Server) @{DistinguishedName=$Identity} }
function Get-ADUser {
    param($Filter,$SearchBase,$Server,$Properties,$Identity)
    $users=@($env:LVS_AD_TEST_USERS | ConvertFrom-Json)
    if ($Identity) {
        $users=@($users | Where-Object { $_.ObjectGUID -eq [string]$Identity })
        if (Test-Path $env:LVS_AD_TEST_MARKER) { foreach ($u in $users) { $u.pwdLastSet='2' } }
    } elseif ($Filter.ToString() -notlike '*$sourceUpn*') { throw 'full UPN missing from reset search' }
    $users
}
function Set-ADAccountPassword {
    param($Identity,$Server,[switch]$Reset,$NewPassword)
    if (!$Reset -or !$NewPassword) { throw 'reset arguments' }
    [string]$Identity | Set-Content -Path $env:LVS_AD_TEST_MARKER
}
Export-ModuleMember -Function *
'@ | Set-Content -Path (Join-Path $moduleDir 'ActiveDirectory.psm1')
function Invoke-Reset($config,$users) {
    $env:LVS_AD_TEST_USERS=ConvertTo-Json -InputObject @($users) -Depth 6 -Compress
    $json=ConvertTo-Json -InputObject $config -Depth 6 -Compress
    $result=$json | & $exe -NoProfile -NonInteractive -File $script
    return ($result | ConvertFrom-Json)
}
function Assert-True($condition,[string]$message) {
    if (!$condition) { throw $message }
}
try {
    $config=@{operation='reset_password';school_id=2;server='test.invalid';domain_dn='DC=test,DC=invalid';
        student_ou='OU=Students,DC=test,DC=invalid';group_ou='OU=Groups,DC=test,DC=invalid';years=@(1,2);
        username='longfirstname.surnam';upn='longfirstname.surnam@test.invalid';source_upn='longfirstname.surnameone@test.invalid';
        first='Test';last='Student';name='Test Student';config_hash='test-hash';apply=$false;change_password=$false;
        ignored_guids=@();reserved_guids=@();linked_guid=$null}
    $user=@{ObjectGUID='10000000-0000-0000-0000-000000000001';SamAccountName=$config.username;UserPrincipalName=$config.source_upn;
        DistinguishedName='CN=Test Student,OU=1A,OU=1de,OU=Students,DC=test,DC=invalid';Name='Test Student';DisplayName='Test Student';
        GivenName='Test';Surname='Student';Enabled=$true;pwdLastSet='1';PasswordNeverExpires=$false;CannotChangePassword=$false}
    $preview=Invoke-Reset $config @($user)
    Assert-True ($preview.status -eq 'preview' -and $preview.upn -eq $user.UserPrincipalName -and !$preview.identity_linked) 'Unlinked full-UPN preview failed'
    Assert-True (!(Test-Path $env:LVS_AD_TEST_MARKER)) 'Preview wrote a password'
    $other=$user.Clone();$other.ObjectGUID='10000000-0000-0000-0000-000000000002'
    Assert-True ((Invoke-Reset $config @($user,$other)).status -eq 'failed') 'Duplicate match accepted'
    $wrong=$user.Clone();$wrong.Surname='Different'
    Assert-True ((Invoke-Reset $config @($wrong)).status -eq 'failed') 'Wrong name accepted'
    $wrong=$user.Clone();$wrong.DistinguishedName=$user.DistinguishedName.Replace('OU=1de','OU=3de')
    Assert-True ((Invoke-Reset $config @($wrong)).status -eq 'failed') 'Other campus accepted'
    $config.reserved_guids=@($user.ObjectGUID)
    Assert-True ((Invoke-Reset $config @($user)).status -eq 'failed') 'Reserved GUID accepted'
    $config.reserved_guids=@();$config.ignored_guids=@($user.ObjectGUID)
    Assert-True ((Invoke-Reset $config @($user)).status -eq 'failed') 'Excluded GUID accepted'
    $config.ignored_guids=@()
    $config.linked_guid=$user.ObjectGUID
    Assert-True ((Invoke-Reset $config @($user)).identity_linked) 'Existing link not respected'
    $config.linked_guid=$null
    $config.apply=$true;$config.expected=$preview.hash;$config.password='Synthetic-Test!9'
    Assert-True ((Invoke-Reset $config @($other)).status -eq 'failed') 'Stale GUID accepted'
    Assert-True (!(Test-Path $env:LVS_AD_TEST_MARKER)) 'Rejected operation wrote a password'
    Assert-True ((Invoke-Reset $config @($user)).status -eq 'success') 'Approved reset failed'
    Assert-True ((Get-Content $env:LVS_AD_TEST_MARKER) -eq $user.ObjectGUID) 'Wrong GUID reset'
    Write-Output 'AD password reset mock tests passed.'
} finally {
    $env:PSModulePath=$oldModulePath
    Remove-Item Env:LVS_AD_TEST_USERS,Env:LVS_AD_TEST_MARKER -ErrorAction SilentlyContinue
    Remove-Item -Path $root -Recurse -Force
}
