Unicode true
!include "MUI2.nsh"
!include "x64.nsh"
Name "Cure Compliance Office Server"
OutFile "${OUTPUT}"
RequestExecutionLevel admin
InstallDir "$PROGRAMFILES64\Cure Compliance Server Setup"
SetCompressor zlib
BrandingText "Cure Compliance - Office Server"
!define MUI_WELCOMEPAGE_TEXT "This installs the complete office server: MySQL, PHP, the web server and Cure Compliance.$\r$\n$\r$\nUse the separate, dedicated Windows server computer. You will enter the office server address and the first administrator's details.$\r$\n$\r$\nAdministrator access and 5 GB of free space are required. Existing installations will not be overwritten."
!insertmacro MUI_PAGE_WELCOME
!insertmacro MUI_PAGE_INSTFILES
!define MUI_FINISHPAGE_TEXT "The office server setup wizard has finished. Give staff the Office-Connection.cure-office file from the desktop folder and the separate desktop app installer.$\r$\n$\r$\nKeep the server computer switched on while staff use the application."
!insertmacro MUI_PAGE_FINISH
!insertmacro MUI_UNPAGE_CONFIRM
!insertmacro MUI_UNPAGE_INSTFILES
!insertmacro MUI_LANGUAGE "English"
Function .onInit
  ${IfNot} ${RunningX64}
    MessageBox MB_ICONSTOP "This installer requires 64-bit Windows."
    Abort
  ${EndIf}
  SetShellVarContext all
  StrCpy $1 $APPDATA
  IfFileExists "$1\CureComplianceServer\*.*" 0 +3
    MessageBox MB_ICONSTOP "An office server installation folder already exists. It will not be overwritten. Ask your administrator to review it before reinstalling."
    Abort
FunctionEnd
Section "Office server"
  SetOutPath "$INSTDIR"
  File /r "${PAYLOAD}\*"
  DetailPrint "Opening the office server configuration wizard..."
  ExecWait '"$WINDIR\Sysnative\WindowsPowerShell\v1.0\powershell.exe" -NoProfile -ExecutionPolicy Bypass -STA -WindowStyle Hidden -File "$INSTDIR\Install-BundledServer.ps1" -Payload "$INSTDIR"' $0
  ${If} $0 != 0
    MessageBox MB_ICONSTOP "Server setup did not finish. Any database files and logs have been preserved. See the error shown by the setup wizard."
    SetErrorLevel 1
    Abort
  ${EndIf}
  WriteUninstaller "$INSTDIR\Uninstall.exe"
  SetRegView 64
  WriteRegStr HKLM "Software\Microsoft\Windows\CurrentVersion\Uninstall\CureComplianceOfficeServer" "DisplayName" "Cure Compliance Office Server"
  WriteRegStr HKLM "Software\Microsoft\Windows\CurrentVersion\Uninstall\CureComplianceOfficeServer" "DisplayVersion" "0.2.0"
  WriteRegStr HKLM "Software\Microsoft\Windows\CurrentVersion\Uninstall\CureComplianceOfficeServer" "Publisher" "Privacy Cure"
  WriteRegStr HKLM "Software\Microsoft\Windows\CurrentVersion\Uninstall\CureComplianceOfficeServer" "UninstallString" '$\"$INSTDIR\Uninstall.exe$\"'
  WriteRegDWORD HKLM "Software\Microsoft\Windows\CurrentVersion\Uninstall\CureComplianceOfficeServer" "NoModify" 1
  WriteRegDWORD HKLM "Software\Microsoft\Windows\CurrentVersion\Uninstall\CureComplianceOfficeServer" "NoRepair" 1
SectionEnd
Section "Uninstall"
  SetShellVarContext all
  StrCpy $1 $APPDATA
  ExecWait '"$WINDIR\Sysnative\WindowsPowerShell\v1.0\powershell.exe" -NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -File "$1\CureComplianceServer\tools\Remove-OfficeServices.ps1" -Force' $0
  ${If} $0 != 0
    MessageBox MB_ICONSTOP "Service removal did not finish. All data has been preserved. Ask your administrator to review the services."
    Abort
  ${EndIf}
  SetRegView 64
  DeleteRegKey HKLM "Software\Microsoft\Windows\CurrentVersion\Uninstall\CureComplianceOfficeServer"
  MessageBox MB_ICONINFORMATION "Server services have been removed. All database files, documents, credentials, logs and installer files have been preserved for recovery."
SectionEnd
