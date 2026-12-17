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
function Get-ADDefaultDomainPasswordPolicy { param($Server) @{MinPasswordLength=4;ComplexityEnabled=$false} }
function Get-ADUserResultantPasswordPolicy { param($Identity,$Server) @{MinPasswordLength=8;ComplexityEnabled=$true} }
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
    Assert-True ($preview.password_policy.minimum_length -eq 4 -and !$preview.password_policy.complexity -and $preview.password_policy.source -eq 'domain') 'Default password policy not returned'
    $individual=$user.Clone();$individual['msDS-ResultantPSO']='CN=TestPolicy,DC=test,DC=invalid'
    $individualPreview=Invoke-Reset $config @($individual)
    Assert-True ($individualPreview.password_policy.minimum_length -eq 8 -and $individualPreview.password_policy.complexity -and $individualPreview.password_policy.source -eq 'account') 'Individual password policy not returned'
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
    $read=$config.Clone();$read.operation='password_status'
    $statusUser=$user.Clone()
    $statusUser.pwdLastSet=[DateTime]::UtcNow.AddDays(-30).ToFileTimeUtc()
    $statusUser['msDS-UserPasswordExpiryTimeComputed']=[DateTime]::UtcNow.AddDays(10).ToFileTimeUtc()
    $valid=Invoke-Reset $read @($statusUser)
    Assert-True ($valid.status -eq 'password_status' -and $valid.state -eq 'valid' -and $valid.expires_at -and $valid.last_set_at) 'Valid password status missing'
    $statusUser['msDS-UserPasswordExpiryTimeComputed']=[DateTime]::UtcNow.AddDays(-1).ToFileTimeUtc()
    Assert-True ((Invoke-Reset $read @($statusUser)).state -eq 'expired') 'Expired password not detected'
    $statusUser['msDS-UserPasswordExpiryTimeComputed']=[long]::MaxValue
    $never=Invoke-Reset $read @($statusUser)
    Assert-True ($never.state -eq 'never' -and !$never.expires_at) 'Never-expiring password not detected'
    $statusUser.pwdLastSet=0;$statusUser['msDS-UserPasswordExpiryTimeComputed']=0
    Assert-True ((Invoke-Reset $read @($statusUser)).state -eq 'must_change') 'Required password change not detected'
    $statusUser.Remove('msDS-UserPasswordExpiryTimeComputed')
    Assert-True ((Invoke-Reset $read @($statusUser)).state -eq 'unknown') 'Missing expiry treated as known'
    $statusUser.Enabled=$false
    Assert-True ((Invoke-Reset $read @($statusUser)).enabled -eq $false) 'Disabled account flag missing'
    $wrongCampus=$statusUser.Clone();$wrongCampus.DistinguishedName=$statusUser.DistinguishedName.Replace('OU=1de','OU=3de')
    Assert-True ((Invoke-Reset $read @($wrongCampus)).status -eq 'failed') 'Password status outside campus accepted'
    Assert-True ((Invoke-Reset $read @($statusUser,$other)).status -eq 'failed') 'Ambiguous password status accepted'
    $read.apply=$true
    Assert-True ((Invoke-Reset $read @($statusUser)).status -eq 'failed') 'Read operation accepted write mode'
    Assert-True (!(Test-Path $env:LVS_AD_TEST_MARKER)) 'Status check wrote a password'
    $config.apply=$true;$config.expected=$individualPreview.hash;$config.password='Test'
    $blocked=Invoke-Reset $config @($individual)
    Assert-True ($blocked.status -eq 'failed' -and $blocked.reason -eq 'password_length' -and $blocked.password_policy.minimum_length -eq 8) 'Individual password length not enforced'
    $config.expected=$preview.hash;$config.password='abc'
    $blocked=Invoke-Reset $config @($user)
    Assert-True ($blocked.status -eq 'failed' -and $blocked.reason -eq 'password_length') 'Short password accepted'
    $config.password='Test'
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
