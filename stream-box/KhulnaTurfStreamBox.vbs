' Khulna Turf Stream Box: the program icon runs this. It starts the Stream Box with no black window
' and opens the control panel in its own window (a second click just brings the same panel back).
Set fso = CreateObject("Scripting.FileSystemObject")
Set sh = CreateObject("WScript.Shell")
dir = fso.GetParentFolderName(WScript.ScriptFullName)
If Not fso.FolderExists(dir & "\state") Then fso.CreateFolder(dir & "\state")
sh.CurrentDirectory = dir
sh.Run """" & dir & "\run.cmd""", 0, False
