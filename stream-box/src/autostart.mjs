import fs from 'node:fs';
import path from 'node:path';

/**
 * "Start by itself when the PC starts" for Windows: a tiny .vbs file in the user's Startup folder
 * that opens START.bat in a small window. The Owner can turn it on or off from the panel.
 * No admin rights are needed. On other systems it reports {supported:false}.
 */
export function createAutostart({startupDir=process.env.APPDATA?path.join(process.env.APPDATA,'Microsoft','Windows','Start Menu','Programs','Startup'):null,batFile,hidden=false,platform=process.platform}={}){
  const file=startupDir?path.join(startupDir,'KhulnaTurfStream.vbs'):null;
  const supported=platform==='win32'&&!!file;
  return {
    supported,file,
    isOn:()=>supported&&fs.existsSync(file),
    enable(){
      if(!supported)throw new Error('Auto-start works on Windows only.');
      const bat=String(batFile).replace(/"/g,'""');
      const vbs=`' Khulna Turf Stream - starts the stream program when this PC starts. Delete this file to turn it off.\r\nSet sh = CreateObject("WScript.Shell")\r\nsh.Run "cmd /c """"${bat}"" auto""", ${hidden?0:7}, False\r\n`;
      fs.mkdirSync(startupDir,{recursive:true});
      fs.writeFileSync(file,vbs);
    },
    disable(){if(file)fs.rmSync(file,{force:true});}
  };
}
