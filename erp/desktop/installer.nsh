; H Dental POS — additions to the Windows installer (electron-builder NSIS).

; Stops the POS and its local services (web server, PHP, database) started from this installation,
; so an update or an uninstall can replace the files.
!macro StopHDentalServices
  nsExec::Exec 'taskkill /F /T /IM "H Dental POS.exe"'
  nsExec::Exec `powershell -NoProfile -ExecutionPolicy Bypass -Command "Get-Process nginx,php-cgi,php,mariadbd -ErrorAction SilentlyContinue | Where-Object { $$_.Path -like '$INSTDIR\*' } | Stop-Process -Force"`
  Sleep 1500
!macroend

!macro customInit
  !insertmacro StopHDentalServices
!macroend

!macro customInstall
  ; Data shared by every Windows user of this PC (database, photos, configuration): kept on updates and uninstall.
  ReadEnvStr $0 PROGRAMDATA
  CreateDirectory "$0\H Dental POS"
  nsExec::Exec 'icacls "$0\H Dental POS" /grant *S-1-5-32-545:(OI)(CI)M /T /Q'
  ; The application writes its configuration next to the code at start (.env, bootstrap/cache).
  nsExec::Exec 'icacls "$INSTDIR\resources\bundle\pos" /grant *S-1-5-32-545:(OI)(CI)M /T /Q'

  ; Other PCs and tablets of the shop network open the POS on port 8900 (local network only).
  nsExec::Exec 'netsh advfirewall firewall delete rule name="H Dental POS"'
  nsExec::Exec 'netsh advfirewall firewall add rule name="H Dental POS" dir=in action=allow protocol=TCP localport=8900 remoteip=localsubnet profile=any'
!macroend

!macro customUnInstall
  !insertmacro StopHDentalServices
  nsExec::Exec 'netsh advfirewall firewall delete rule name="H Dental POS"'
  ; The data in ProgramData\H Dental POS is kept on purpose (database and photos of the client).
!macroend
