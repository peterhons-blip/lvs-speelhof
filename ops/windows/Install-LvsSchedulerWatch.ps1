#Requires -RunAsAdministrator
[CmdletBinding(SupportsShouldProcess)]
param([ValidateRange(10,180)][int]$MaxMinutes = 45)
$ErrorActionPreference = 'Stop'
$root = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
$name = 'PHP Cronjob Laravel LVS'
$watch = 'LVS - Schedulerbewaking'
$task = Get-ScheduledTask -TaskName $name -TaskPath '\'
$action = $task.Actions[0]
if ($task.Actions.Count -ne 1 -or $action.WorkingDirectory.TrimEnd('\') -ne $root -or
    $action.Execute -ne 'C:\xampp\php\php.exe' -or $action.Arguments -ne 'artisan schedule:run' -or
    $task.Triggers.Count -ne 1 -or $task.Triggers[0].Repetition.Interval -ne 'PT1M') {
    throw 'Onverwachte bestaande taak. Controleer de installatie en trigger.'
}
if (Get-ScheduledTask -TaskName $watch -TaskPath '\' -ErrorAction SilentlyContinue) {
    throw 'Bewaking bestaat al. Bestaande taken blijven ongewijzigd.'
}
Push-Location $root
try {
    & $action.Execute artisan portal:watch-scheduler --check
    if ($LASTEXITCODE -ne 0) { throw 'Controle mislukt. Geen taken aangepast.' }
} finally { Pop-Location }
if (!$PSCmdlet.ShouldProcess($name,"Uitvoeren zonder aanmelding, limiet $MaxMinutes minuten en aparte bewaking toevoegen")) { return }
$backup = Join-Path $env:LOCALAPPDATA ("LVS-scheduler-" + (Get-Date -Format yyyyMMdd-HHmmss) + '.xml')
Export-ScheduledTask -TaskName $name -TaskPath '\' | Set-Content -Path $backup -Encoding Unicode
Write-Output "Originele taakdefinitie (zonder wachtwoord): $backup"
$user = $task.Principal.UserId
$credential = Get-Credential -UserName $user -Message 'Geef lokaal de gegevens van het bestaande taakaccount op'
if (!$credential -or $credential.UserName -ne $user) { throw 'Account niet bevestigd.' }
try {
    $login = @{User=$user;Password=$credential.GetNetworkCredential().Password}
    $trigger = New-ScheduledTaskTrigger -Once -At ((Get-Date).AddMinutes(1)) -RepetitionInterval (New-TimeSpan -Minutes 1)
    $settings = New-ScheduledTaskSettingsSet -MultipleInstances IgnoreNew -ExecutionTimeLimit (New-TimeSpan -Minutes 2) -StartWhenAvailable
    $check = New-ScheduledTaskAction -Execute $action.Execute -Argument 'artisan portal:watch-scheduler' -WorkingDirectory $root
    Register-ScheduledTask -TaskName $watch -TaskPath '\' -Action $check -Trigger $trigger -Settings $settings -RunLevel Limited @login | Out-Null
    $task.Settings.ExecutionTimeLimit = "PT$($MaxMinutes)M"
    $task.Settings.MultipleInstances = 'IgnoreNew'
    $task.Settings.StartWhenAvailable = $true
    Set-ScheduledTask -TaskName $name -TaskPath '\' -Settings $task.Settings @login | Out-Null
    Get-ScheduledTask -TaskPath '\' -TaskName $name,$watch |
        Select-Object TaskName,State,@{Name='Logon';Expression={$_.Principal.LogonType}},@{Name='Limit';Expression={$_.Settings.ExecutionTimeLimit}}
} finally {
    Remove-Variable login,credential -ErrorAction SilentlyContinue
}
