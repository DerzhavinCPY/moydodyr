@echo off
setlocal
cd /d "%~dp0"
set "MD_PS=%SystemRoot%\System32\WindowsPowerShell\v1.0\powershell.exe"
if exist "%SystemRoot%\Sysnative\WindowsPowerShell\v1.0\powershell.exe" set "MD_PS=%SystemRoot%\Sysnative\WindowsPowerShell\v1.0\powershell.exe"
"%MD_PS%" -NoLogo -NoProfile -ExecutionPolicy Bypass -File "%~dp0environment\launcher\Start.ps1" %*
set "MD_EXIT=%ERRORLEVEL%"
if not "%MD_EXIT%"=="0" if not "%MD_NO_PAUSE%"=="1" pause
exit /b %MD_EXIT%
