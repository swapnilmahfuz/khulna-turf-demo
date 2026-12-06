; Khulna Turf Stream Box: Windows installer (Inno Setup 6). Built by .github/workflows/stream-box-installer.yml.
; Installs for the current Windows user only (no administrator password needed) and bundles Node.js and ffmpeg,
; so nothing is downloaded on the turf PC. Settings (.env) and state\ stay when the program is updated or removed.
#ifndef AppVersion
  #define AppVersion "1.1.0"
#endif
#define AppName "Khulna Turf Stream Box"

[Setup]
AppId={{7E1D6C0A-3F52-4B8E-9A47-5B2C8D1F0A33}
AppName={#AppName}
AppVersion={#AppVersion}
AppPublisher=Khulna Turf
DefaultDirName={localappdata}\Programs\Khulna Turf Stream Box
DisableProgramGroupPage=yes
DisableDirPage=auto
PrivilegesRequired=lowest
OutputDir=Output
OutputBaseFilename=KhulnaTurfStreamBox-Setup-{#AppVersion}
SetupIconFile=icon.ico
UninstallDisplayIcon={app}\icon.ico
UninstallDisplayName={#AppName}
Compression=lzma2/max
SolidCompression=yes
WizardStyle=modern
ArchitecturesAllowed=x64compatible
ArchitecturesInstallIn64BitMode=x64compatible
CloseApplications=yes
RestartApplications=no

[Languages]
Name: "english"; MessagesFile: "compiler:Default.isl"

[Tasks]
Name: "desktopicon"; Description: "Create a &Desktop icon"; GroupDescription: "Icons:"
Name: "autostart"; Description: "Start the live &automatically when this PC starts"; GroupDescription: "Options:"; Flags: unchecked

[Files]
Source: "..\bin\*"; DestDir: "{app}\bin"; Flags: ignoreversion recursesubdirs
Source: "..\src\*"; DestDir: "{app}\src"; Flags: ignoreversion recursesubdirs
Source: "..\panel\*"; DestDir: "{app}\panel"; Flags: ignoreversion recursesubdirs
Source: "..\tools\node\*"; DestDir: "{app}\tools\node"; Flags: ignoreversion recursesubdirs
Source: "..\tools\ffmpeg\*"; DestDir: "{app}\tools\ffmpeg"; Flags: ignoreversion recursesubdirs
Source: "..\package.json"; DestDir: "{app}"; Flags: ignoreversion
Source: "..\README.md"; DestDir: "{app}"; Flags: ignoreversion
Source: "..\CAMERA-SETUP.html"; DestDir: "{app}"; Flags: ignoreversion
Source: "..\run.cmd"; DestDir: "{app}"; Flags: ignoreversion
Source: "..\KhulnaTurfStreamBox.vbs"; DestDir: "{app}"; Flags: ignoreversion
Source: "icon.ico"; DestDir: "{app}"; Flags: ignoreversion

[Dirs]
Name: "{app}\state"

[Icons]
Name: "{autoprograms}\{#AppName}"; Filename: "{sys}\wscript.exe"; Parameters: """{app}\KhulnaTurfStreamBox.vbs"""; WorkingDir: "{app}"; IconFilename: "{app}\icon.ico"
Name: "{autoprograms}\Camera setup guide"; Filename: "{app}\CAMERA-SETUP.html"
Name: "{autodesktop}\{#AppName}"; Filename: "{sys}\wscript.exe"; Parameters: """{app}\KhulnaTurfStreamBox.vbs"""; WorkingDir: "{app}"; IconFilename: "{app}\icon.ico"; Tasks: desktopicon

[Run]
Filename: "{sys}\wscript.exe"; Parameters: """{app}\KhulnaTurfStreamBox.vbs"""; WorkingDir: "{app}"; Description: "Open {#AppName} now"; Flags: postinstall nowait skipifsilent

[UninstallRun]
Filename: "{sys}\WindowsPowerShell\v1.0\powershell.exe"; Parameters: "-NoProfile -ExecutionPolicy Bypass -Command ""Get-CimInstance Win32_Process | Where-Object {{ $_.ExecutablePath -like '{app}\tools\node\*' }} | ForEach-Object {{ Stop-Process -Id $_.ProcessId -Force }}"""; Flags: runhidden; RunOnceId: "StopStreamBox"

[UninstallDelete]
Type: files; Name: "{userstartup}\KhulnaTurfStream.vbs"

[Code]
procedure StopRunning();
var R: Integer;
begin
  { an update: stop the running Stream Box first so its files can be replaced }
  Exec(ExpandConstant('{sys}\WindowsPowerShell\v1.0\powershell.exe'),
    '-NoProfile -ExecutionPolicy Bypass -Command "Get-CimInstance Win32_Process | Where-Object { $_.ExecutablePath -like ''' + ExpandConstant('{app}') + '\tools\node\*'' } | ForEach-Object { Stop-Process -Id $_.ProcessId -Force }"',
    '', SW_HIDE, ewWaitUntilTerminated, R);
end;

function PrepareToInstall(var NeedsRestart: Boolean): String;
begin
  StopRunning();
  Result := '';
end;

procedure CurStepChanged(CurStep: TSetupStep);
var Vbs: String;
begin
  if (CurStep = ssPostInstall) and WizardIsTaskSelected('autostart') then
  begin
    Vbs := ''' Khulna Turf Stream Box: starts the live when this PC starts. Delete this file to turn it off.' + #13#10 +
           'Set sh = CreateObject("WScript.Shell")' + #13#10 +
           'sh.Run "cmd /c """"' + ExpandConstant('{app}') + '\run.cmd"" auto""", 0, False' + #13#10;
    SaveStringToFile(ExpandConstant('{userstartup}\KhulnaTurfStream.vbs'), Vbs, False);
  end;
end;
