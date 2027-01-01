const {chromium}=require('playwright'),fs=require('fs'),path=require('path');
const S=__dirname,u=f=>'data:font/woff2;base64,'+fs.readFileSync(path.join(S,'../fonts',f),'base64');
const fontcss=()=>`@font-face{font-family:'EB Garamond';font-weight:400 800;src:url(${u('EBGaramond-wght.woff2')})}@font-face{font-family:'EB Garamond';font-style:italic;font-weight:400 800;src:url(${u('EBGaramond-Italic-wght.woff2')})}@font-face{font-family:'Montserrat';font-weight:100 900;src:url(${u('Montserrat-wght.woff2')})}`;
const js=()=>['outlines.js','mono.js','herald.js'].filter(f=>fs.existsSync(S+'/'+f)).map(f=>fs.readFileSync(S+'/'+f,'utf8')).join('');
async function open(){const b=await chromium.launch(),p=await b.newPage();p.on('pageerror',e=>console.error('PAGE',e.message));
 await p.setContent(`<style>${fontcss()}html,body{margin:0;background:transparent}svg{display:block}</style><p style="font-family:'EB Garamond'">a<i>a</i></p><p style="font-family:Montserrat">a</p><div id=r></div><script>${js()}</script>`);await p.evaluate(()=>document.fonts.ready);
 await p.evaluate(()=>document.querySelectorAll('p').forEach(e=>e.remove()));return{b,p}}
async function shot(p,svg,w,h,out,alpha){await p.setViewportSize({width:w,height:h});await p.evaluate(([s,w,h])=>{r.innerHTML=s;const e=r.firstElementChild;e.setAttribute('width',w);e.setAttribute('height',h)},[svg,w,h]);fs.mkdirSync(path.dirname(out),{recursive:true});await p.screenshot({path:out,omitBackground:!!alpha,type:out.endsWith('jpg')?'jpeg':'png',...(out.endsWith('jpg')?{quality:92}:{})})}
module.exports={open,shot,fontcss,js};
