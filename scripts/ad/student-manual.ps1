# Single student, explicit approval only. Never deletes accounts or creates groups/OUs.
$ErrorActionPreference='Stop'
[Console]::InputEncoding=[System.Text.UTF8Encoding]::new($false)
[Console]::OutputEncoding=[System.Text.UTF8Encoding]::new($false)
$stage='preflight'
try {
    Import-Module ActiveDirectory
    $c=[Console]::In.ReadToEnd() | ConvertFrom-Json
    $restoreTransfer=($c.operation -eq 'transfer' -and [bool]$c.transfer_guid -and ![string]::IsNullOrWhiteSpace([string]$c.transfer_archive_ou))
    $auth=@{}
    if ($c.credential_user) {
        $auth.Credential=[System.Management.Automation.PSCredential]::new([string]$c.credential_user,(ConvertTo-SecureString $c.credential_password -AsPlainText -Force))
    }
    if ($c.operation -eq 'password_status' -and $c.apply) { throw 'read only operation' }
    $server=$c.server
    if ((Get-ADRootDSE -Server $server @auth).defaultNamingContext -ne $c.domain_dn) { throw 'domain' }
    $root=(Get-ADOrganizationalUnit -Identity $c.student_ou -Server $server @auth).DistinguishedName
    $groupRoot=if ($c.operation -ne 'password_status') { (Get-ADOrganizationalUnit -Identity $c.group_ou -Server $server @auth).DistinguishedName }
    function InScope([string]$dn) {
        foreach ($y in $c.years) {
            $branch='OU='+$y+'de,'+$root
            if ($dn.EndsWith(','+$branch,[StringComparison]::OrdinalIgnoreCase)) { return $true }
        }
        return $false
    }
    $target='';$g=$null
    if ($c.operation -notin @('password_options','reset_password','password_status')) {
    $target=(Get-ADOrganizationalUnit -Identity $c.target -Server $server @auth).DistinguishedName
    if (!(InScope $target)) { throw 'target' }
    $groupName=[string]$c.group
    $groups=@(Get-ADGroup -Filter {Name -eq $groupName} -SearchBase $groupRoot -Server $server @auth)
    if ($groups.Count -ne 1 -or $groups[0].GroupCategory -ne 'Security') { throw 'group' }
    $g=$groups[0]
    }
    $sam=[string]$c.username; $upn=[string]$c.upn
    $properties=@('memberOf','UserPrincipalName','pwdLastSet','PasswordNeverExpires','CannotChangePassword','title','department','company','description','GivenName','Surname','DisplayName')
    if ($c.transfer_guid) {
        if ($c.operation -ne 'transfer' -or $c.school_id -ne 1 -or $c.linked_guid -or $c.check_password_options) { throw 'invalid link handoff' }
        $sourceUpn=[string]$c.source_upn
        $matches=@(Get-ADUser -Filter {SamAccountName -eq $sam -or UserPrincipalName -eq $upn -or UserPrincipalName -eq $sourceUpn} -SearchBase $c.domain_dn -Server $server @auth -Properties $properties)
        if ($matches.Count -ne 1) { throw 'ambiguous transfer' }
        $candidate=$matches[0]
        if ([string]$candidate.ObjectGUID -ne $c.transfer_guid -or $candidate.SamAccountName -ne $sam -or
            $candidate.UserPrincipalName -notin @($upn,$sourceUpn) -or $c.ignored_guids -contains $c.transfer_guid) { throw 'transfer identity' }
        foreach ($pair in @(@{actual=$candidate.GivenName;expected=$c.first},@{actual=$candidate.Surname;expected=$c.last})) {
            if ([string]::IsNullOrWhiteSpace([string]$pair.expected) -or (([string]$pair.actual).Trim() -replace '\s+',' ') -ne (([string]$pair.expected).Trim() -replace '\s+',' ')) { throw 'transfer name' }
        }
    } elseif ($c.operation -in @('reset_password','password_status')) {
        if ($c.operation -eq 'reset_password') { $properties+= 'msDS-ResultantPSO' }
        else { $properties+= 'msDS-UserPasswordExpiryTimeComputed' }
        $sourceUpn=[string]$c.source_upn
        $matches=@(Get-ADUser -Filter {SamAccountName -eq $sam -or UserPrincipalName -eq $upn -or UserPrincipalName -eq $sourceUpn} -SearchBase $c.domain_dn -Server $server @auth -Properties $properties)
    } else {
        $matches=@(Get-ADUser -Filter {SamAccountName -eq $sam -or UserPrincipalName -eq $upn} -SearchBase $c.domain_dn -Server $server @auth -Properties $properties)
    }
    if ($c.linked_guid) {
        $linked=Get-ADUser -Identity ([guid]$c.linked_guid) -Server $server @auth -Properties $properties
        if (@($matches | Where-Object {$_.ObjectGUID -ne $linked.ObjectGUID}).Count -gt 0) { throw 'identity conflict' }
        $matches=@($linked)
    }
    $old=@();$source='';$guid=''
    if ($c.operation -eq 'create') {
        if ($matches.Count -ne 0) { throw 'existing account' }
        # A matching name alone is not an identity conflict: staff and students can share names.
        # Exact SAM/UPN collisions are blocked by the checks above and below.
        $collision=@(Get-ADObject -Filter {SamAccountName -eq $sam -or UserPrincipalName -eq $upn} -SearchBase $c.domain_dn -Server $server @auth)
        if ($collision.Count -ne 0) { throw 'identity collision' }
    } elseif ($c.operation -in @('move','password_options','transfer','reactivate','reset_password','password_status')) {
        if ($matches.Count -ne 1) { if ($c.operation -eq 'reset_password') { throw 'reset account not unique' }; throw 'source' }
        $sourceDn=$matches[0].DistinguishedName
        if ($c.operation -eq 'reactivate') {
            if (!$c.linked_guid -or $matches[0].Enabled -or !$sourceDn.EndsWith(','+$c.archive_ou,[StringComparison]::OrdinalIgnoreCase) -or $matches[0].SamAccountName -ne $sam -or $matches[0].UserPrincipalName -ne $upn) { throw 'reactivation identity or scope' }
        } elseif ($c.operation -eq 'transfer') {
            if ($c.school_id -ne 1) { throw 'transfer scope' }
            if ($restoreTransfer) {
                if ($c.enabled -ne $true -or $candidate.Enabled -ne $false) { throw 'invalid archive state' }
                $archive=Get-ADOrganizationalUnit -Identity $c.transfer_archive_ou -Server $server @auth
                $parent=$sourceDn -replace '^CN=(?:\\.|[^,\\])+,',''
                if ($parent -ne $archive.DistinguishedName -or $parent -ne $c.transfer_archive_ou) { throw 'wrong archive' }
            } else {
                if (!$sourceDn.EndsWith(',OU=1de,'+$root,[StringComparison]::OrdinalIgnoreCase) -and !$sourceDn.EndsWith(',OU=2de,'+$root,[StringComparison]::OrdinalIgnoreCase)) { throw 'transfer source' }
                if (!$matches[0].Enabled) { throw 'disabled transfer account' }
            }
        } elseif (!(InScope $sourceDn)) { throw 'source' }
        if ($c.reserved_guids -contains ([string]$matches[0].ObjectGUID)) { throw 'identity already linked to another student' }
        if (!$matches[0].Enabled -and !$restoreTransfer -and $c.operation -notin @('reactivate','password_status')) { throw 'disabled account' }
        $u=$matches[0];$source=$u.DistinguishedName;$guid=[string]$u.ObjectGUID
        if ($c.operation -in @('reset_password','password_status')) {
            if ($c.linked_guid) {
                if ([string]$u.ObjectGUID -ne [string]$c.linked_guid) { throw 'unconfirmed password reset identity' }
            } else {
                # Exact account identifiers plus independent name check; never reset on name alone.
                if ($c.ignored_guids -contains $guid -or $u.SamAccountName -ne $sam -or $u.UserPrincipalName -notin @($upn,$sourceUpn)) { throw 'reset identity mismatch' }
                function NormalizeName([string]$value) { return ($value.Trim() -replace '\s+',' ') }
                $first=NormalizeName ([string]$u.GivenName); $last=NormalizeName ([string]$u.Surname)
                $expectedFirst=NormalizeName ([string]$c.first); $expectedLast=NormalizeName ([string]$c.last)
                if (!$expectedFirst -or !$expectedLast -or ($first -and $first -ne $expectedFirst) -or ($last -and $last -ne $expectedLast)) { throw 'reset identity mismatch' }
                if (!$first -or !$last) {
                    $full=NormalizeName ([string]$c.name)
                    $reverse=NormalizeName ($expectedLast+' '+$expectedFirst)
                    if ((NormalizeName ([string]$u.Name)) -notin @($full,$reverse) -and (NormalizeName ([string]$u.DisplayName)) -notin @($full,$reverse)) { throw 'reset identity mismatch' }
                }
            }
            if ($c.operation -eq 'reset_password' -and $c.change_password -and ($u.PasswordNeverExpires -or $u.CannotChangePassword)) { throw 'incompatible password options' }
        }
        if ($c.operation -eq 'password_status') {
            # The DC computes this with the effective password policy (including any PSO).
            $expiry=$u.'msDS-UserPasswordExpiryTimeComputed'
            $state='unknown';$expiresAt=$null;$lastSetAt=$null
            if ($null -ne $u.pwdLastSet -and [long]$u.pwdLastSet -gt 0) {
                $lastSetAt=[DateTime]::FromFileTimeUtc([long]$u.pwdLastSet).ToString('yyyy-MM-ddTHH:mm:ss.fffZ')
            }
            if ($null -ne $expiry) {
                if ([long]$expiry -eq [long]::MaxValue) { $state='never' }
                elseif ([long]$expiry -eq 0 -and $null -ne $u.pwdLastSet -and [long]$u.pwdLastSet -eq 0) { $state='must_change' }
                elseif ([long]$expiry -gt 0) {
                    $date=[DateTime]::FromFileTimeUtc([long]$expiry)
                    $expiresAt=$date.ToString('yyyy-MM-ddTHH:mm:ss.fffZ')
                    $state=if ($date -le [DateTime]::UtcNow) { 'expired' } else { 'valid' }
                }
            }
            @{status='password_status';state=$state;expires_at=$expiresAt;last_set_at=$lastSetAt;enabled=[bool]$u.Enabled} | ConvertTo-Json -Compress
            exit 0
        }
        if ($c.operation -in @('move','transfer','reactivate')) { foreach ($dn in @($u.memberOf)) {
            if (!$dn -or $dn -eq $g.DistinguishedName -or !$dn.EndsWith(",$groupRoot",[StringComparison]::OrdinalIgnoreCase)) { continue }
            $existing=Get-ADGroup -Identity $dn -Server $server @auth
            # Only known class groups, or a confirmed former first/second-year class group.
            # For a transfer the source class OU provides the exact group name.
            $formerClass=$null
            if ($c.operation -eq 'transfer' -and $source -match ',OU=([^,]+),OU=[12]de,') { $formerClass=$Matches[1] }
            if ($existing.GroupCategory -eq 'Security' -and (($c.known_groups -contains $existing.Name) -or ($formerClass -and $existing.Name -eq $formerClass))) { $old+= $existing.DistinguishedName }
        }
        }
    } else { throw 'operation' }
    if ($c.operation -in @('move','transfer','create','reactivate')) {
        $objectName=if ($c.operation -eq 'create') {[string]$c.name} else {[string]$u.Name}
        $sameName=@(Get-ADObject -Filter 'Name -eq $objectName' -SearchBase $target -SearchScope OneLevel -Server $server @auth)
        if (@($sameName | Where-Object { [string]$_.ObjectGUID -ne $guid }).Count -gt 0) { throw 'target object name conflict' }
    }
    $organization=$null
    if ($c.check_organization) { $organization=[ordered]@{title=[string]$c.title;department=[string]$c.department;company=[string]$c.company;description=[string]$c.description} }
    $sha=[Security.Cryptography.SHA256]::Create()
    $organizationState=if ($c.operation -eq 'reset_password') { [string]$u.CannotChangePassword } elseif ($c.check_organization) { @([string]$u.title,[string]$u.department,[string]$u.company,[string]$u.description) -join '|' } else { '' }
    $signature=(@($c.config_hash,$source,$guid,$target,[string]$g.ObjectGUID,[string]$u.pwdLastSet,[string]$u.PasswordNeverExpires,$organizationState,(@($old|Sort-Object)-join '|')) -join [Environment]::NewLine)
    if ($c.operation -eq 'reset_password') {
        # Bind the actual target identity (including actual UPN, not the derived UPN) to approval.
        $signature+= [Environment]::NewLine + (@([string]$u.SamAccountName,[string]$u.UserPrincipalName,[string]$u.Name,[string]$u.GivenName,[string]$u.Surname,[string]$u.DisplayName) -join [Environment]::NewLine)
    }
    $passwordPolicy=$null
    if ($c.operation -eq 'reset_password') {
        # The resultant PSO applies to this exact verified user; if none is
        # assigned, use the actual configured domain's default policy.
        $policySource='domain'
        if ($u.'msDS-ResultantPSO') {
            $policy=Get-ADUserResultantPasswordPolicy -Identity $u.ObjectGUID -Server $server @auth
            $policySource='account'
        } else {
            $policy=Get-ADDefaultDomainPasswordPolicy -Server $server @auth
        }
        if (!$policy -or $null -eq $policy.MinPasswordLength -or $null -eq $policy.ComplexityEnabled) { throw 'password policy unavailable' }
        $passwordPolicy=@{minimum_length=[int]$policy.MinPasswordLength;complexity=[bool]$policy.ComplexityEnabled;source=$policySource}
    }
    if ($restoreTransfer) { $signature+="|restore|$($c.transfer_archive_ou)|$($candidate.pwdLastSet)" }
    $hash=[BitConverter]::ToString($sha.ComputeHash([Text.Encoding]::UTF8.GetBytes($signature))).Replace('-','')
    if (!$c.apply) {
        $previewSam=if ($c.operation -eq 'reset_password') { [string]$u.SamAccountName } else { $sam }
        $previewUpn=if ($c.operation -eq 'reset_password') { [string]$u.UserPrincipalName } else { $upn }
        $adName=if ($c.operation -eq 'reset_password') { [string]$u.Name } else { '' }
        @{status='preview';restore_transfer=$restoreTransfer;hash=$hash;name=$c.name;username=$previewSam;upn=$previewUpn;ad_name=$adName;password_policy=$passwordPolicy;identity_linked=[bool]$c.linked_guid;source=$source;target=$target;group=$g.Name;remove=$old;operation=$c.operation;password_options=($c.operation -eq 'password_options' -or ($c.operation -in @('move','transfer','reactivate') -and $c.check_password_options));organization=$organization;change_password=[bool]$c.change_password;never_expires=[bool]$c.never_expires} | ConvertTo-Json -Depth 5 -Compress
        exit 0
    }
    if ($c.expected -ne $hash) { throw 'stale preview' }
    if ($c.operation -eq 'reset_password') {
        if ([string]::IsNullOrWhiteSpace([string]$c.password) -or ([string]$c.password).Length -lt $passwordPolicy.minimum_length) {
            @{status='failed';stage='preflight';reason='password_length';password_policy=$passwordPolicy} | ConvertTo-Json -Compress
            exit 1
        }
        $stage='password reset'
        Set-ADAccountPassword -Identity $u.ObjectGUID -Server $server @auth -Reset -NewPassword (ConvertTo-SecureString $c.password -AsPlainText -Force)
        $stage='verify password reset'
        $check=Get-ADUser -Identity $u.ObjectGUID -Server $server @auth -Properties pwdLastSet
        if (!(InScope $check.DistinguishedName) -or !$check.Enabled -or [string]$check.pwdLastSet -eq [string]$u.pwdLastSet) { throw 'verify reset' }
        if ($c.change_password) {
            $stage='password change at logon'
            Set-ADUser -Identity $u.ObjectGUID -Server $server @auth -ChangePasswordAtLogon $true
            if ([string](Get-ADUser -Identity $u.ObjectGUID -Server $server @auth -Properties pwdLastSet).pwdLastSet -ne '0') { throw 'verify reset options' }
        }
        @{status='success';stage='verify'} | ConvertTo-Json -Compress
        exit 0
    }
    if ($c.operation -eq 'create') {
        $stage='create'
        $params=@{Name=$c.name;GivenName=$c.first;Surname=$c.last;DisplayName=$c.name;SamAccountName=$sam;UserPrincipalName=$upn;Path=$target;Server=$server;Enabled=$false;PassThru=$true}
        foreach ($key in @('title','department','company','description')) { if ($c.$key) { $params[$key]=$c.$key } }
        $u=New-ADUser @params @auth
        $stage='password'
        Set-ADAccountPassword -Identity $u.ObjectGUID -Server $server @auth -Reset -NewPassword (ConvertTo-SecureString $c.password -AsPlainText -Force)
        $stage='account options'
        Set-ADUser -Identity $u.ObjectGUID -Server $server @auth -PasswordNeverExpires ([bool]$c.never_expires) -CannotChangePassword ([bool]$c.cannot_change) -ChangePasswordAtLogon ([bool]$c.change_password)
        if ($c.expiry) { Set-ADAccountExpiration -Identity $u.ObjectGUID -Server $server @auth -DateTime ([datetime]::ParseExact($c.expiry,'yyyy-MM-dd',[Globalization.CultureInfo]::InvariantCulture)) }
        $stage='group'
        Add-ADGroupMember -Identity $g.ObjectGUID -Members $u.ObjectGUID -Server $server @auth
        if ($c.enabled) { $stage='enable';Enable-ADAccount -Identity $u.ObjectGUID -Server $server @auth }
    } elseif ($c.operation -in @('move','transfer','reactivate')) {
        $stage='move'
        if (!$source.EndsWith(",$target",[StringComparison]::OrdinalIgnoreCase)) { Move-ADObject -Identity $u.ObjectGUID -TargetPath $target -Server $server @auth }
        $stage='add group'
        $u=Get-ADUser -Identity $u.ObjectGUID -Server $server @auth -Properties memberOf,pwdLastSet,PasswordNeverExpires,title,department,company,description
        if ($u.memberOf -notcontains $g.DistinguishedName) { Add-ADGroupMember -Identity $g.ObjectGUID -Members $u.ObjectGUID -Server $server @auth }
        $stage='remove old group'
        foreach ($dn in $old) { Remove-ADGroupMember -Identity $dn -Members $u.ObjectGUID -Server $server @auth -Confirm:$false }
    }
    if ($c.operation -eq 'transfer') {
        $stage='department'
        if ($c.department) { Set-ADUser -Identity $u.ObjectGUID -Server $server @auth -Department $c.department }
    }
    if ($c.operation -ne 'create' -and $c.check_organization) {
        $stage='organization attributes'
        $attributeMap=@{title='Title';department='Department';company='Company';description='Description'}
        foreach ($key in $attributeMap.Keys) {
            $attribute=$attributeMap[$key]
            $value=[string]$c.$key
            $current=[string]$u.$attribute
            if ($current -cne $value) {
                if ($value.Length -eq 0) {
                    Set-ADUser -Identity $u.ObjectGUID -Server $server @auth -Clear $attribute
                } else {
                    Set-ADUser -Identity $u.ObjectGUID -Server $server @auth -Replace @{$attribute=$value}
                }
            }
        }
    }
    if ($c.operation -ne 'create' -and ($c.operation -eq 'password_options' -or $c.check_password_options)) {
        $stage='account options'
        if ($c.change_password -and $c.never_expires) { throw 'incompatible options' }
        # Set only the requested flags, never reset the password.
        if ($c.change_password) {
            Set-ADUser -Identity $u.ObjectGUID -Server $server @auth -PasswordNeverExpires $false
            Set-ADUser -Identity $u.ObjectGUID -Server $server @auth -ChangePasswordAtLogon $true
        } else {
            if ([string]$u.pwdLastSet -eq '0') { Set-ADUser -Identity $u.ObjectGUID -Server $server @auth -ChangePasswordAtLogon $false }
            Set-ADUser -Identity $u.ObjectGUID -Server $server @auth -PasswordNeverExpires ([bool]$c.never_expires)
        }
    }
    $stage='verify'
    $final=Get-ADUser -Identity $u.ObjectGUID -Server $server @auth -Properties memberOf,pwdLastSet,PasswordNeverExpires,title,department,company,description
    if ($c.operation -ne 'password_options' -and (!$final.DistinguishedName.EndsWith(",$target",[StringComparison]::OrdinalIgnoreCase) -or $final.memberOf -notcontains $g.DistinguishedName)) { throw 'verify' }
    if ($c.operation -eq 'password_options' -or ($c.operation -in @('move','transfer','reactivate') -and $c.check_password_options)) {
        if (!(InScope $final.DistinguishedName) -or [bool]$final.PasswordNeverExpires -ne [bool]$c.never_expires -or (([string]$final.pwdLastSet -eq '0') -ne [bool]$c.change_password)) { throw 'verify password options' }
    }
    if ($c.operation -in @('move','transfer','reactivate')) {
        foreach ($dn in $old) { if ($final.memberOf -contains $dn) { throw 'verify old class membership' } }
    }
    if ($c.operation -ne 'create' -and $c.check_organization) {
        foreach ($key in @('title','department','company','description')) {
            $attribute=$attributeMap[$key]
            if ([string]$final.$attribute -cne [string]$c.$key) { throw 'verify organization attributes' }
        }
    }
    if ($c.operation -eq 'reactivate') {
        if ($final.Enabled) { throw 'unexpected enabled account' }
        $stage='enable'
        Enable-ADAccount -Identity $u.ObjectGUID -Server $server @auth
        $stage='verify'
        if (!(Get-ADUser -Identity $u.ObjectGUID -Server $server @auth).Enabled) { throw 'verify enabled' }
    }
    if ($c.operation -eq 'create' -and $final.Enabled -ne [bool]$c.enabled) { throw 'verify enabled' }
    if ($c.transfer_guid) {
        if ($restoreTransfer) {
            if ($final.Enabled -ne $false -or [string]$final.ObjectGUID -ne $c.transfer_guid -or
                $final.SamAccountName -ne $candidate.SamAccountName -or $final.UserPrincipalName -ne $candidate.UserPrincipalName -or
                [string]$final.pwdLastSet -ne [string]$candidate.pwdLastSet) { throw 'archive verification' }
            $stage='enable'
            Enable-ADAccount -Identity $u.ObjectGUID -Server $server @auth
            $stage='verify'
            $final=Get-ADUser -Identity $u.ObjectGUID -Server $server @auth -Properties memberOf,pwdLastSet,UserPrincipalName
            if (!$final.DistinguishedName.EndsWith(",$target",[StringComparison]::OrdinalIgnoreCase) -or $final.memberOf -notcontains $g.DistinguishedName) { throw 'restore verification' }
        }
        if (!$final.Enabled -or [string]$final.ObjectGUID -ne $c.transfer_guid -or
            $final.SamAccountName -ne $candidate.SamAccountName -or $final.UserPrincipalName -ne $candidate.UserPrincipalName -or
            [string]$final.pwdLastSet -ne [string]$candidate.pwdLastSet) { throw 'transfer verification' }
        @{status='success';stage=$stage;reactivated=$restoreTransfer;transfer_guid=[string]$final.ObjectGUID} | ConvertTo-Json -Compress
    } else {
        @{status='success';stage=$stage} | ConvertTo-Json -Compress
    }
} catch {
    # Return diagnostic identifiers, not exception messages or command arguments.
    $kind=$_.Exception.GetType().Name
    $category=[string]$_.CategoryInfo.Category
    $code=[string]$_.FullyQualifiedErrorId
    $native=$_.Exception.HResult
    @{status='failed';stage=$stage;error_type=$kind;category=$category;error_id=$code;hresult=$native} | ConvertTo-Json -Compress
    exit 1
}
