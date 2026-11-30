// Starts the panel with fakes for the browser test (e2e/stream-panel.mjs). Prints the URL, runs until killed.
import {startFixture} from './panel-fixture.mjs';
const f=await startFixture({port:Number(process.argv[2])||0});
console.log('PANEL_URL '+f.info.url);
console.log('ENV_FILE '+f.envFile);
process.on('SIGTERM',async()=>{await f.close();process.exit(0);});
process.on('SIGINT',async()=>{await f.close();process.exit(0);});
setInterval(()=>{},1<<30);
