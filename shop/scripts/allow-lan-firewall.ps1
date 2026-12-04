# Run this once from an elevated PowerShell (right-click > Run as administrator).
# It opens TCP 8787 on private/domain networks so other devices can reach `npm run dev`.
$ErrorActionPreference = 'Stop'
$ruleName = 'H Dental Products dev (8787)'

$isAdmin = ([Security.Principal.WindowsPrincipal] [Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole(
  [Security.Principal.WindowsBuiltInRole]::Administrator
)
if (-not $isAdmin) {
  Write-Error 'Administrator rights are required. Right-click the file and choose "Run as administrator".'
  exit 1
}

if (-not (Get-NetFirewallRule -DisplayName $ruleName -ErrorAction SilentlyContinue)) {
  New-NetFirewallRule -DisplayName $ruleName -Direction Inbound -Protocol TCP -LocalPort 8787 -Action Allow -Profile Domain,Private | Out-Null
}

Write-Host "Firewall rule ready: $ruleName"
