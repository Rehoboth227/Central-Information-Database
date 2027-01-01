// Renders the intro (16:9 and 9:16) and the blank animated lower third. node motion.js
const L=require('./lib.js'),{spawn,execFileSync}=require('child_process'),fs=require('fs'),path=require('path');const M=path.join(__dirname,'../motion');fs.mkdirSync(M,{recursive:true});
execFileSync('python3',[__dirname+'/sound.py',M+'/herald-call.wav']);execFileSync('ffmpeg',['-y','-v','error','-i',M+'/herald-call.wav','-b:a','192k',M+'/herald-call.mp3']);
const inPage=require('./logo-motion.js');
async function run(p,fn,W,H,dur,args,out,alpha){const F=30;await p.setViewportSize({width:W,height:H});const f=spawn('ffmpeg',['-y','-v','error','-f','image2pipe','-framerate',F+'','-c:v','png','-i','-',...args,path.join(M,out)],{stdio:['pipe','inherit','inherit']});const done=new Promise(r=>f.on('close',r));
 for(let i=0;i<dur*F;i++){await p.evaluate(([fn,t,W,H])=>{r.innerHTML=window[fn](t,W,H);r.firstElementChild.setAttribute('width',W);r.firstElementChild.setAttribute('height',H)},[fn,i/F,W,H]);const b=await p.screenshot({omitBackground:!!alpha});if(!f.stdin.write(b))await new Promise(r=>f.stdin.once('drain',r))}f.stdin.end();await done}
(async()=>{const{b,p}=await L.open();await p.evaluate(inPage);const v=['-i',M+'/herald-call.wav','-c:v','libx264','-crf','16','-preset','slow','-pix_fmt','yuv420p','-c:a','aac','-b:a','192k','-movflags','+faststart','-t','5'];
 await run(p,'intro',1920,1080,5,v,'herald-intro-16x9.mp4');await run(p,'intro',1080,1920,5,v,'herald-intro-9x16.mp4');
 await run(p,'lower',1920,1080,6,['-c:v','prores_ks','-profile:v','4444','-pix_fmt','yuva444p10le'],'herald-lower-third-blank.mov',1);
 execFileSync('ffmpeg',['-y','-v','error','-i',M+'/herald-lower-third-blank.mov','-c:v','libvpx-vp9','-pix_fmt','yuva420p','-crf','20','-b:v','0',M+'/herald-lower-third-blank.webm']);
 await b.close()})()
