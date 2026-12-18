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
    if ($env:LVS_TRANSFER_STATE) {
        $current=Get-Content -Raw $env:LVS_TRANSFER_STATE | ConvertFrom-Json
        if ($Identity -and [string]$Identity -ne $current.ObjectGUID) { throw 'Wrong account read' }
        return $current
    }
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
function Get-ADGroup {
    param($Filter,$SearchBase,$Identity,$Server)
    $name=if ($Identity) { ($Identity -split ',')[0].Substring(3) } else { '3A' }
    [pscustomobject]@{Name=$name;DistinguishedName="CN=$name,OU=Groups,DC=test,DC=invalid";
        GroupCategory='Security';ObjectGUID='30000000-0000-0000-0000-000000000003'}
}
function Get-ADObject { param($Filter,$SearchBase,$SearchScope,$Server) }
function Update-Fixture($id,$change) {
    $record=Get-Content -Raw $env:LVS_TRANSFER_STATE | ConvertFrom-Json
    if ([string]$id -ne $record.ObjectGUID) { throw 'Wrong account changed' }
    & $change $record
    $record | ConvertTo-Json -Depth 6 | Set-Content $env:LVS_TRANSFER_STATE
}
function Move-ADObject {
    param($Identity,$TargetPath,$Server)
    Update-Fixture $Identity { param($u) $u.DistinguishedName="CN=Test Student,$TargetPath" }
}
function Add-ADGroupMember {
    param($Identity,$Members,$Server)
    if ($Identity -ne '30000000-0000-0000-0000-000000000003') { throw 'Wrong group' }
    Update-Fixture $Members { param($u) $u.memberOf+=@('CN=3A,OU=Groups,DC=test,DC=invalid') }
}
function Remove-ADGroupMember {
    param($Identity,$Members,$Server,$Confirm)
    Update-Fixture $Members { param($u) $u.memberOf=@($u.memberOf | Where-Object { $_ -ne $Identity }) }
}
function Set-ADUser {
    param($Identity,$Department,$Server)
    Update-Fixture $Identity { param($u) $u.Department=$Department }
}
function Disable-ADAccount {
    param($Identity,$Server)
    Update-Fixture $Identity { param($u) $u.Enabled=$false }
}
function Enable-ADAccount {
    param($Identity,$Server)
    Update-Fixture $Identity { param($u)
        if ($u.memberOf -notcontains 'CN=3A,OU=Groups,DC=test,DC=invalid' -or $u.DistinguishedName -notlike '*,OU=3A,OU=3de,*') { throw 'Too early' }
        $u.Enabled=$true
    }
}
function New-ADUser { throw 'Creation forbidden in transfer test' }
Export-ModuleMember -Function *
'@ | Set-Content -Path (Join-Path $moduleDir 'ActiveDirectory.psm1')
function Invoke-StudentScript($config,$users) {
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
    $preview=Invoke-StudentScript $config @($user)
    Assert-True ($preview.status -eq 'preview' -and $preview.upn -eq $user.UserPrincipalName -and !$preview.identity_linked) 'Unlinked full-UPN preview failed'
    Assert-True ($preview.password_policy.minimum_length -eq 4 -and !$preview.password_policy.complexity -and $preview.password_policy.source -eq 'domain') 'Default password policy not returned'
    $individual=$user.Clone();$individual['msDS-ResultantPSO']='CN=TestPolicy,DC=test,DC=invalid'
    $individualPreview=Invoke-StudentScript $config @($individual)
    Assert-True ($individualPreview.password_policy.minimum_length -eq 8 -and $individualPreview.password_policy.complexity -and $individualPreview.password_policy.source -eq 'account') 'Individual password policy not returned'
    Assert-True (!(Test-Path $env:LVS_AD_TEST_MARKER)) 'Preview wrote a password'
    $other=$user.Clone();$other.ObjectGUID='10000000-0000-0000-0000-000000000002'
    Assert-True ((Invoke-StudentScript $config @($user,$other)).status -eq 'failed') 'Duplicate match accepted'
    $wrong=$user.Clone();$wrong.Surname='Different'
    Assert-True ((Invoke-StudentScript $config @($wrong)).status -eq 'failed') 'Wrong name accepted'
    $wrong=$user.Clone();$wrong.DistinguishedName=$user.DistinguishedName.Replace('OU=1de','OU=3de')
    Assert-True ((Invoke-StudentScript $config @($wrong)).status -eq 'failed') 'Other campus accepted'
    $config.reserved_guids=@($user.ObjectGUID)
    Assert-True ((Invoke-StudentScript $config @($user)).status -eq 'failed') 'Reserved GUID accepted'
    $config.reserved_guids=@();$config.ignored_guids=@($user.ObjectGUID)
    Assert-True ((Invoke-StudentScript $config @($user)).status -eq 'failed') 'Excluded GUID accepted'
    $config.ignored_guids=@()
    $config.linked_guid=$user.ObjectGUID
    Assert-True ((Invoke-StudentScript $config @($user)).identity_linked) 'Existing link not respected'
    $config.linked_guid=$null
    $read=$config.Clone();$read.operation='password_status'
    $statusUser=$user.Clone()
    $statusUser.pwdLastSet=[DateTime]::UtcNow.AddDays(-30).ToFileTimeUtc()
    $statusUser['msDS-UserPasswordExpiryTimeComputed']=[DateTime]::UtcNow.AddDays(10).ToFileTimeUtc()
    $valid=Invoke-StudentScript $read @($statusUser)
    Assert-True ($valid.status -eq 'password_status' -and $valid.state -eq 'valid' -and $valid.expires_at -and $valid.last_set_at) 'Valid password status missing'
    $statusUser['msDS-UserPasswordExpiryTimeComputed']=[DateTime]::UtcNow.AddDays(-1).ToFileTimeUtc()
    Assert-True ((Invoke-StudentScript $read @($statusUser)).state -eq 'expired') 'Expired password not detected'
    $statusUser['msDS-UserPasswordExpiryTimeComputed']=[long]::MaxValue
    $never=Invoke-StudentScript $read @($statusUser)
    Assert-True ($never.state -eq 'never' -and !$never.expires_at) 'Never-expiring password not detected'
    $statusUser.pwdLastSet=0;$statusUser['msDS-UserPasswordExpiryTimeComputed']=0
    Assert-True ((Invoke-StudentScript $read @($statusUser)).state -eq 'must_change') 'Required password change not detected'
    $statusUser.Remove('msDS-UserPasswordExpiryTimeComputed')
    Assert-True ((Invoke-StudentScript $read @($statusUser)).state -eq 'unknown') 'Missing expiry treated as known'
    $statusUser.Enabled=$false
    Assert-True ((Invoke-StudentScript $read @($statusUser)).enabled -eq $false) 'Disabled account flag missing'
    $wrongCampus=$statusUser.Clone();$wrongCampus.DistinguishedName=$statusUser.DistinguishedName.Replace('OU=1de','OU=3de')
    Assert-True ((Invoke-StudentScript $read @($wrongCampus)).status -eq 'failed') 'Password status outside campus accepted'
    Assert-True ((Invoke-StudentScript $read @($statusUser,$other)).status -eq 'failed') 'Ambiguous password status accepted'
    $read.apply=$true
    Assert-True ((Invoke-StudentScript $read @($statusUser)).status -eq 'failed') 'Read operation accepted write mode'
    Assert-True (!(Test-Path $env:LVS_AD_TEST_MARKER)) 'Status check wrote a password'
    $config.apply=$true;$config.expected=$individualPreview.hash;$config.password='Test'
    $blocked=Invoke-StudentScript $config @($individual)
    Assert-True ($blocked.status -eq 'failed' -and $blocked.reason -eq 'password_length' -and $blocked.password_policy.minimum_length -eq 8) 'Individual password length not enforced'
    $config.expected=$preview.hash;$config.password='abc'
    $blocked=Invoke-StudentScript $config @($user)
    Assert-True ($blocked.status -eq 'failed' -and $blocked.reason -eq 'password_length') 'Short password accepted'
    $config.password='Test'
    Assert-True ((Invoke-StudentScript $config @($other)).status -eq 'failed') 'Stale GUID accepted'
    Assert-True (!(Test-Path $env:LVS_AD_TEST_MARKER)) 'Rejected operation wrote a password'
    Assert-True ((Invoke-StudentScript $config @($user)).status -eq 'success') 'Approved reset failed'
    Assert-True ((Get-Content $env:LVS_AD_TEST_MARKER) -eq $user.ObjectGUID) 'Wrong GUID reset'
    Write-Output 'AD password reset mock tests passed.'

    Remove-Item $env:LVS_AD_TEST_MARKER
    $env:LVS_TRANSFER_STATE=Join-Path $root 'transfer.json'
    $oldGroup='CN=2A,OU=Groups,DC=test,DC=invalid'
    $extraGroup='CN=Library,OU=Groups,DC=test,DC=invalid'
    $pupil=@{ObjectGUID='11111111-2222-3333-4444-555555555555';SamAccountName='pupil.test';
        UserPrincipalName='pupil.test@test.invalid';GivenName='Test';Surname='Student';Name='Test Student';Enabled=$true;pwdLastSet='123456';
        DistinguishedName='CN=Test Student,OU=2A,OU=2de,OU=Students,DC=test,DC=invalid';
        memberOf=@($oldGroup,$extraGroup);Department='Tichelrij';PasswordNeverExpires=$true}
    $pupil | ConvertTo-Json | Set-Content $env:LVS_TRANSFER_STATE
    $initial=Get-Content -Raw $env:LVS_TRANSFER_STATE
    $transfer=@{operation='transfer';school_id=1;server='test.invalid';domain_dn='DC=test,DC=invalid';
        student_ou=$config.student_ou;group_ou=$config.group_ou;years=@(3,4,5,6,7);
        target='OU=3A,OU=3de,OU=Students,DC=test,DC=invalid';group='3A';known_groups=@('3A');
        username=$pupil.SamAccountName;upn=$pupil.UserPrincipalName;department='Speelhof';
        config_hash='transfer-fixture';apply=$false;reserved_guids=@($pupil.ObjectGUID)}
    $blocked=Invoke-StudentScript $transfer @($pupil)
    Assert-True ($blocked.status -eq 'failed' -and $blocked.stage -eq 'preflight') 'Reserved GUID accepted'
    $transfer.reserved_guids=@()
    $unlinked=Invoke-StudentScript $transfer @($pupil)
    Assert-True ($unlinked.status -eq 'preview') 'Existing unlinked preview failed'
    $transfer.first='Test'
    $transfer.last='Student'
    $transfer.source_upn=$pupil.UserPrincipalName
    $transfer.transfer_guid='22222222-2222-3333-4444-555555555555'
    Assert-True ((Invoke-StudentScript $transfer @($pupil)).status -eq 'failed') 'Different GUID accepted'
    $transfer.transfer_guid=$pupil.ObjectGUID
    $transfer.last='Other'
    Assert-True ((Invoke-StudentScript $transfer @($pupil)).status -eq 'failed') 'Different surname accepted'
    $transfer.last='Student'
    $plan=Invoke-StudentScript $transfer @($pupil)
    Assert-True ($plan.status -eq 'preview' -and $plan.remove.Count -eq 1 -and $plan.remove[0] -eq $oldGroup) 'Transfer plan incorrect'
    Assert-True ((Get-Content -Raw $env:LVS_TRANSFER_STATE) -ceq $initial) 'Preview changed AD'
    $transfer.apply=$true
    $transfer.expected=$plan.hash
    $result=Invoke-StudentScript $transfer @($pupil)
    Assert-True ($result.status -eq 'success') ('Transfer failed at '+$result.stage+' '+$result.error_id)
    Assert-True ($result.transfer_guid -eq $pupil.ObjectGUID) 'Transferred GUID not confirmed'
    $after=Get-Content -Raw $env:LVS_TRANSFER_STATE | ConvertFrom-Json
    Assert-True ($after.ObjectGUID -eq $pupil.ObjectGUID -and $after.Enabled -and $after.pwdLastSet -eq $pupil.pwdLastSet) 'Account identity changed'
    Assert-True ($after.SamAccountName -eq $pupil.SamAccountName -and $after.UserPrincipalName -eq $pupil.UserPrincipalName) 'Login changed'
    Assert-True ($after.Department -eq 'Speelhof' -and $after.DistinguishedName -eq ('CN=Test Student,'+$transfer.target)) 'Wrong destination'
    Assert-True ($after.memberOf -contains $extraGroup -and $after.memberOf -notcontains $oldGroup -and $after.memberOf -contains 'CN=3A,OU=Groups,DC=test,DC=invalid') 'Group memberships incorrect'
    Assert-True (!(Test-Path $env:LVS_AD_TEST_MARKER)) 'Transfer reset password'
    Write-Output 'AD campus transfer mock tests passed.'

    $archive='OU=Archive,'+$transfer.student_ou
    $pupil.memberOf=@($extraGroup)
    $manualScript=$script
    $script=Join-Path $PSScriptRoot '../../scripts/ad/student-departure.ps1'
    $departure=@{operation='archive';credential_user='fixture';credential_password='fictional';server=$transfer.server;
        domain_dn=$transfer.domain_dn;student_ou=$transfer.student_ou;group_ou=$transfer.group_ou;archive_ou=$archive;
        years=@(1,2);guid=$pupil.ObjectGUID;username=$pupil.SamAccountName;upn=$pupil.UserPrincipalName}
    foreach ($enabled in @($false,$true)) {
        $pupil.Enabled=$enabled
        $pupil | ConvertTo-Json | Set-Content $env:LVS_TRANSFER_STATE
        $record=Invoke-StudentScript $departure @($pupil)
        Assert-True ($record.status -eq 'success' -and $record.was_enabled -eq $enabled -and $record.object_guid -eq $pupil.ObjectGUID) ('Archive failed at '+$record.stage)
    }
    $script=$manualScript
    $transfer.apply=$false
    $transfer.enabled=$true
    Assert-True ((Invoke-StudentScript $transfer @($pupil)).status -eq 'failed') 'Disabled transfer without proof'
    $transfer.transfer_archive_ou='OU=Other,'+$transfer.student_ou
    Assert-True ((Invoke-StudentScript $transfer @($pupil)).status -eq 'failed') 'Wrong archive accepted'
    $transfer.transfer_archive_ou=$archive
    $plan=Invoke-StudentScript $transfer @($pupil)
    Assert-True ($plan.status -eq 'preview' -and $plan.restore_transfer) 'Missing archive preview'
    $transfer.expected=$plan.hash
    $transfer.apply=$true
    $result=Invoke-StudentScript $transfer @($pupil)
    Assert-True ($result.status -eq 'success' -and $result.reactivated -and $result.transfer_guid -eq $pupil.ObjectGUID) ('Restore failed at '+$result.stage)
    $after=Get-Content -Raw $env:LVS_TRANSFER_STATE | ConvertFrom-Json
    Assert-True ($after.Enabled -and $after.pwdLastSet -eq $pupil.pwdLastSet -and $after.memberOf -contains $extraGroup) 'Account not preserved'
    Assert-True (!(Test-Path $env:LVS_AD_TEST_MARKER)) 'Restore reset password'
    Write-Output 'AD summer transfer mock tests passed.'
} finally {
    $env:PSModulePath=$oldModulePath
    Remove-Item Env:LVS_TRANSFER_STATE,Env:LVS_AD_TEST_USERS,Env:LVS_AD_TEST_MARKER -ErrorAction SilentlyContinue
    Remove-Item -Path $root -Recurse -Force
}
