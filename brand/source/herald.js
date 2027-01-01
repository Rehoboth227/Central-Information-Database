/* The Herald: one library draws every logo, cover and card. Runs in a browser. Needs outlines.js first. */
const Herald=(()=>{
const C={navy:'#00133F',night:'#000B2A',blue:'#0D3478',gold:'#E0A52B',light:'#FBDD83',bronze:'#85590A',white:'#FFFFFF',mist:'#EDF1F8'};
let uid=0;const id=()=>'h'+(++uid);
const esc=s=>String(s??'').replace(/[&<>"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
const mix=(a,b,t)=>{const p=h=>[1,3,5].map(i=>parseInt(h.substr(i,2),16)),x=p(a),y=p(b);return '#'+x.map((v,i)=>Math.round(v+(y[i]-v)*t).toString(16).padStart(2,'0')).join('')};
const n=v=>+v.toFixed(2);

/* ---------- lettering, redrawn from the supplied logo ---------- */
function stem(l,r,sl,sr,t,b,k){ // bracketed stem; sl/sr = serif ends [top,bottom] or null for none
 const h=5*k,c=40*k;const TR=sr[0]!=null,BR=sr[1]!=null;
 return `M${sl} ${t}H${TR?sr[0]:r}`+(TR?`C${sr[0]} ${t+h} ${sr[0]-4*k} ${t+h} ${sr[0]-9*k} ${t+h*1.3}C${r+8*k} ${t+h*2.2} ${r} ${t+h*4} ${r} ${t+c}`:'')
 +`V${BR?b-c:b}`+(BR?`C${r} ${b-h*4} ${r+8*k} ${b-h*2.2} ${sr[1]-9*k} ${b-h*1.3}C${sr[1]-4*k} ${b-h} ${sr[1]} ${b-h} ${sr[1]} ${b}`:'')
 +`H${sl}C${sl} ${b-h} ${sl+4*k} ${b-h} ${sl+9*k} ${b-h*1.3}C${l-8*k} ${b-h*2.2} ${l} ${b-h*4} ${l} ${b-c}V${t+c}C${l} ${t+h*4} ${l-8*k} ${t+h*2.2} ${sl+9*k} ${t+h*1.3}C${sl+4*k} ${t+h} ${sl} ${t+h} ${sl} ${t}Z`}
const rect=(x,y,w,h)=>`M${x} ${y}h${w}v${h}h${-w}Z`;
const LET={
H:stem(81,116,56,[141,141],166,394,1)+stem(235,270,209,[294,294],166,394,1)+rect(112,269,127,15),
E:stem(393,429,369,[null,null],166,394,1)
 +'M420 166H529L533 211C533 215 528 215 527 212C521 190 512 180 490 180H420Z'
 +'M420 270H476C493 270 500 263 504 251C505 248 508 248 508 251V306C508 309 505 309 504 306C500 292 493 284 476 284H420Z'
 +'M420 394V364H429C429 376 433 380 444 380H492C518 380 531 367 540 345C541 343 545 343 545 347L537 394Z',
R:stem(645,681,621,[null,705],166,394,1)
 +'M672 166H716C764 166 794 190 794 228C794 257 776 276 746 286L798 362C810 379 820 387 835 390V394H806C782 394 771 388 760 372L713 301C708 293 703 292 694 292H672V281H703C738 281 755 262 755 230C755 197 738 178 704 178C688 178 681 179 681 190L672 200Z',
A:'M1006 163C1010 163 1012 164 1014 169L1091 358C1100 379 1108 387 1123 390V394H1037V390C1053 389 1061 380 1055 364L1038 320H953L937 362C931 379 938 389 955 390V394H889V390C904 388 911 380 920 360L999 169C1001 164 1003 163 1006 163ZM995 216L959 306H1031Z',
L:stem(1221,1257,1197,[1282,null],166,394,1)+'M1248 394V364H1257C1257 376 1261 380 1272 380H1309C1334 380 1348 367 1357 344C1358 341 1362 342 1362 346L1355 394Z',
D:stem(1451,1487,1427,[null,null],166,394,1)+'M1478 166H1530C1606 166 1651 210 1651 279C1651 348 1606 394 1530 394H1478V362L1487 360C1487 377 1492 381 1522 381C1580 381 1614 344 1614 280C1614 217 1580 179 1522 179C1492 179 1487 182 1487 200L1478 196Z'};
const THE=
 stem(698.5,711,691,[null,717.5],34,121,.42)
 +'M669 34H743V50C743 53 740 53 739.5 50C737 41 732 38.500 722 38.500H690C680 38.500 674 41 671 50C670 53 667 53 667 50Z'
 +stem(797,810,791,[816,816],34,121,.42)+stem(856,869,850,[875,875],34,121,.42)+rect(808,73,50,5)
 +stem(933,946,928,[null,null],34,121,.42)
 +'M942 34H986.500L988 49C988 51 986 51 985.500 49C982 41 978 38.500 968 38.500H942Z'
 +'M942 72.500H964C971 72.500 974 71 975.500 68.500C976.500 67.500 978 68 978 69V84C978 86 976 86 975.500 84.500C974 79.500 971 77.500 964 77.500H942Z'
 +'M942 121V112H946C946 116 947.500 117 951 117H970C980 117 985 114 989 106.500C989.500 105 991 105 991 107L989.500 121Z';
const CROWN='M839 575C842 580 844 587 845.500 591C850 590 853 596 848.500 600C846 603 845 607 847 611C851 619 861 618 866 610C865 606 866 601 868.500 601C871 601 871.500 605 869.500 608C871 616 880 620 886 612C889 607 886 604 886 602C887 599 893 600 898.500 593.500C894 611 888 629 884 646Q839 637 795 646C790 629 784 611 779.500 593.500C785 600 791 599 792 602C792 604 789 607 792 612C798 620 807 616 808.500 608C806.500 605 807 601 809.500 601C812 601 813 606 812 610C817 618 827 619 831 611C833 607 832 603 829.500 600C825 596 828 590 832.500 591C834 587 836 580 839 575ZM839 624a6.500 6.500 0 1 0 .01 0ZM797 652Q839 645 882 652V656H797Z';
const word=Object.values(LET).join('');

/* ---------- trumpet: drawn along its own axis, so it can be lengthened for covers ---------- */
function geo({b1=160,b2=480}={}){const f=b2+65,e=b2+325;return{b1,b2,f,e,
 tube:k=>`M44 ${n(19*k)}L${b1} ${n(22*k)}L${b2} ${n(39*k)}L${f} ${n(43*k)}C${f+105} ${n(50*k)} ${f+200} ${n(108*k)} ${e} ${n(182*k)}`,
 back:k=>`L${e} ${n(182*k)}C${f+200} ${n(108*k)} ${f+105} ${n(50*k)} ${f} ${n(43*k)}L${b2} ${n(39*k)}L${b1} ${n(22*k)}L44 ${n(19*k)}Z`,
 cup:k=>`M8 ${n(40*k)}C22 ${n(36*k)} 24 ${n(20*k)} 46 ${n(19*k)}`,cupb:k=>`L46 ${n(19*k)}C24 ${n(20*k)} 22 ${n(36*k)} 8 ${n(40*k)}Z`,
 cx:e+7}}
const SH=[[-1,'#B37A12'],[-.86,'#E9B437'],[-.62,'#FFE794'],[-.45,'#FFF3BE'],[-.28,'#F8D264'],[0,'#DFA62C'],[.3,'#C28717'],[.6,'#94610B'],[.82,'#7A4E08'],[.93,'#B98220'],[1,'#8F5F0E']];
const shade=k=>{for(let i=1;i<SH.length;i++)if(k<=SH[i][0]){const a=SH[i-1],b=SH[i];return mix(a[1],b[1],(k-a[0])/(b[0]-a[0]))}return SH.at(-1)[1]};
function trumpet(mode,o={}){const g=geo(o),band=o.band||C.navy;let s='';const N=26;
 const bands=(c,w)=>[[g.b1-9,22.5],[g.b1+17,24],[g.b2-14,39],[g.b2+14,41]].map(([u,r])=>`<path d="M${u} ${-r-1}Q${u+9} 0 ${u} ${r+1}" fill="none" stroke="${c}" stroke-width="${w}"/>`).join('');
 const rx=38,ry=184;
 if(mode==='full'){const g1=id(),g2=id(),g3=id();
  s+=`<defs><linearGradient id="${g1}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#F6CE62"/><stop offset=".3" stop-color="#FFEFB0"/><stop offset=".6" stop-color="#D79B22"/><stop offset="1" stop-color="#F3C552"/></linearGradient>
<linearGradient id="${g2}" x1="0" y1="0" x2=".5" y2="1"><stop offset="0" stop-color="#5A3804"/><stop offset=".45" stop-color="#A87315"/><stop offset=".72" stop-color="#F0C04C"/><stop offset="1" stop-color="#8A5A0B"/></linearGradient>
<linearGradient id="${g3}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#C98F1D"/><stop offset=".3" stop-color="#FFEDA6"/><stop offset=".6" stop-color="#CB921F"/><stop offset="1" stop-color="#855609"/></linearGradient></defs>`;
  for(let i=0;i<N;i++){const k=-1+2*i/N;s+=`<path d="${g.cup(k)}${g.cupb(1)}" fill="${shade(k+1/N)}"/>`}
  for(let i=0;i<N;i++){const k=-1+2*i/N;s+=`<path d="${g.tube(k)}${g.back(1)}" fill="${shade(k+1/N)}"/>`}
  s+=`<rect x="-13" y="-43" width="26" height="86" rx="12" fill="url(#${g3})"/>`+bands(band,8.5)
  +`<ellipse cx="${g.cx}" cy="0" rx="${rx}" ry="${ry}" fill="url(#${g1})"/><ellipse cx="${g.cx+5}" cy="-1" rx="${rx-11}" ry="${ry-16}" fill="#7A4D07"/><ellipse cx="${g.cx+7}" cy="0" rx="${rx-13}" ry="${ry-19}" fill="url(#${g2})"/>`;
 }else{const ink=o.ink||C.gold,cut=mode==='mono'?o.paper:band;
  s+=`<path d="${g.cup(-1)}${g.cupb(1)}${g.tube(-1)}${g.back(1)}" fill="${ink}"/><rect x="-13" y="-43" width="26" height="86" rx="12" fill="${ink}"/>${bands(cut,9.5)}<ellipse cx="${g.cx}" cy="0" rx="${rx}" ry="${ry}" fill="${ink}"/>`
  +(mode==='mono'?`<ellipse cx="${g.cx+6}" cy="0" rx="${rx-14}" ry="${ry-20}" fill="${o.paper}"/>`:`<ellipse cx="${g.cx+6}" cy="0" rx="${rx-13}" ry="${ry-19}" fill="${o.deep||C.bronze}"/>`)}
 return s}
const RAYS=['M983 178L1092 97L1163 66L1114 111Z','M1001 246L1153 221L1229 214L1161 235Z','M1003 319L1143 345L1214 379L1146 367Z'];
const pennant=(x,y0,w,y1,notch,y0r=y0)=>`M${x} ${y0}L${x+w} ${y0r}V${y1}L${x+w/2} ${y1-notch}L${x} ${y1}Z`;
/* keyline: the same pennant offset inward by i */
function keyline(x,y0,w,y1,notch,i,y0r=y0,open=true){const h=w/2,len=Math.hypot(h,notch),yb=y1-i*(len+notch)/h*1, yn=y1-notch-i*len/h;
 return `M${x+i} ${y0}V${n(yb)}L${x+h} ${n(yn)}L${x+w-i} ${n(yb)}V${y0r}`+(open?'':'Z')}
const cross=(cx,y,h,w,t)=>{const a=t/2,f=t*.13,ay=y+h*.36;const x0=cx-w/2,x1=cx+w/2;return `M${cx-a-f} ${y}H${cx+a+f}L${cx+a} ${y+t*.3}V${ay-a}H${x1-t*.3}L${x1} ${ay-a-f}V${ay+a+f}L${x1-t*.3} ${ay+a}H${cx+a}V${y+h-t*.3}L${cx+a+f} ${y+h}H${cx-a-f}L${cx-a} ${y+h-t*.3}V${ay+a}H${x0+t*.3}L${x0} ${ay+a+f}V${ay-a-f}L${x0+t*.3} ${ay-a}H${cx-a}V${y+t*.3}Z`};
const AX='translate(92 394) rotate(-9.87)';
/* emblem in its own 1240x880 space. mode: full|flat|mono; ground: light|dark */
function emblem(mode='full',ground='light',o={}){const dark=ground==='dark';let s='';
 const ring='M602 757A377 377 0 0 0 802 378',ring2='M719 194A377 377 0 1 0 259 762';
 const P=o.parts||{};const show=k=>P[k]!==false;
 if(mode==='full'){const g=id(),b=id(),c=id();
  s+=`<defs><linearGradient id="${g}" x1="40" y1="120" x2="800" y2="760" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#F2C65A"/><stop offset=".22" stop-color="#FFE9A0"/><stop offset=".45" stop-color="#C98E1C"/><stop offset=".7" stop-color="#F0C04C"/><stop offset="1" stop-color="#B57C14"/></linearGradient>
<linearGradient id="${b}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="${dark?'#123F86':'#000C2C'}"/><stop offset=".35" stop-color="${dark?'#062358':'#001A4D'}"/><stop offset="1" stop-color="${dark?'#000F33':'#00123A'}"/></linearGradient>
<linearGradient id="${c}" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#FFE48C"/><stop offset=".5" stop-color="#F0BC42"/><stop offset="1" stop-color="#C98E1C"/></linearGradient></defs>`;
  if(show('ring'))s+=`<path d="${ring2}${ring}" fill="none" stroke="url(#${g})" stroke-width="22"/>`;
  if(show('banner'))s+=`<g>${ban(`url(#${b})`,`url(#${g})`)}<path d="${cross(430,441,249,173,32)}" fill="url(#${c})"/></g>`;
  if(show('trumpet'))s+=`<g transform="${AX}">${trumpet('full',{band:dark?C.night:C.navy})}</g>`;
  if(show('rays'))s+=RAYS.map(r=>`<path d="${r}" fill="url(#${c})"/>`).join('');
 }else if(mode==='mono'&&typeof HERALD_MONO!=='undefined'&&!o.raw){return `<path transform="scale(.25)" d="${HERALD_MONO}" fill="${o.ink}" fill-rule="evenodd"/>`}else{const ink=mode==='mono'?o.ink:C.gold,paper=o.paper||(dark?C.navy:C.white),bf=mode==='mono'?ink:(dark?C.blue:C.navy),kl=mode==='mono'?paper:ink;
  if(show('ring'))s+=`<path d="${ring2}${ring}" fill="none" stroke="${ink}" stroke-width="22"/>`;
  if(show('banner'))s+=ban(bf,kl)+`<path d="${cross(430,441,249,173,32)}" fill="${kl}"/>`;
  if(mode==='mono')s+=`<g transform="${AX}"><path d="${geo().tube(-1)}${geo().back(1)}" fill="${paper}" stroke="${paper}" stroke-width="22"/></g>`;
  if(show('trumpet'))s+=`<g transform="${AX}">${trumpet(mode,{ink,paper,band:mode==='mono'?paper:dark?C.navy:C.navy})}</g>`;
  if(show('rays'))s+=RAYS.map(r=>`<path d="${r}" fill="${ink}"/>`).join('')}
 return s;
 function ban(fill,line){const yL=372,yR=330;return dark&&mode!=='mono'?`<path d="${pennant(248,yL,365,866,76,yR)}" fill="${fill}"/><path d="${keyline(248,yL,365,866,76,8.5,yR)}" fill="none" stroke="${line}" stroke-width="17"/>`
  :`<path d="${pennant(248,yL,365,866,76,yR)}" fill="${fill}"/><path d="${keyline(248,yL,365,866,76,27,yR)}" fill="none" stroke="${line}" stroke-width="16"/>`}}

/* ---------- lockups (1080-unit artboard of the original) ---------- */
const INK={light:{h:C.navy,t:'#B57C12',tag:C.navy,c:'#B57C12'},dark:{h:C.white,t:C.gold,tag:C.gold,c:C.gold}};
function palette(mode,ground,o){return mode==='mono'?{h:o.ink,t:o.ink,tag:o.ink,c:o.ink}:INK[ground]}
function goldFill(mode){if(mode!=='full')return null;const g=id();return[g,`<defs><linearGradient id="${g}" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#F7D067"/><stop offset=".5" stop-color="#D79B22"/><stop offset="1" stop-color="#F0BF4B"/></linearGradient></defs>`]}
function wordmark(mode,ground,o={},rules=true){const p=palette(mode,ground,o);return `<g transform="translate(120 585) scale(.5)"><path d="${THE}" fill="${p.t}"/><path d="${word}" fill="${p.h}"/></g>`+(rules?`<path d="M149 621h274v2h-274ZM647 621h299v2h-299Z" fill="${p.t}"/>`:'')}
function tagline(mode,ground,o={}){const p=palette(mode,ground,o),t=HERALD_OUTLINES.tag,k=799/t.w;return `<path transform="translate(148 ${846}) scale(${n(k*1000)/1000})" d="${t.d}" fill="${p.tag}"/>`}
function crown(mode,ground,o={}){const p=palette(mode,ground,o);return `<path transform="translate(120 585) scale(.5)" d="${CROWN}" fill="${p.c}" fill-rule="evenodd"/><path d="M335 895h155v2h-155ZM589 895h155v2h-155Z" fill="${p.c}"/>`}
const mark=(mode,ground,o)=>`<g transform="translate(317 150) scale(.5)">${emblem(mode,ground,o)}</g>`;
const svg=(vb,body,w,h)=>{const[x,y,W,H]=vb;return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="${vb.join(' ')}" width="${w||W}" height="${h||Math.round((w||W)*H/W)}">${body}</svg>`};
const LOGO={
 primary:(m,g,o)=>({vb:[140,160,820,762],s:mark(m,g,o)+wordmark(m,g,o)+tagline(m,g,o)+crown(m,g,o)}),
 stacked:(m,g,o)=>({vb:[140,160,820,630],s:mark(m,g,o)+wordmark(m,g,o)}),
 horizontal:(m,g,o)=>({vb:[0,0,1560,440],s:`<g transform="translate(0 2) scale(.5)">${emblem(m,g,o)}</g><g transform="translate(545 -468) scale(1)">${wordmark(m,g,o)}</g>`}),
 wordmark:(m,g,o)=>({vb:[140,594,814,194],s:wordmark(m,g,o)}),
 emblem:(m,g,o)=>({vb:[14,18,1230,862],s:emblem(m,g,o)}),
 endorsed:(m,g,o)=>{const p=palette(m,g,o),e=HERALD_OUTLINES.end;return{vb:[140,160,820,700],s:mark(m,g,o)+wordmark(m,g,o)+`<path transform="translate(${n(547-e.w*.3/2)} 840) scale(.3)" d="${e.d}" fill="${p.tag}"/>`}}};
/* small icon: pennant on a short pole, cross knocked out. For 16-64px. */
function icon(bg,pen,line){return (bg?`<rect width="64" height="64" rx="14" fill="${bg}"/>`:'')+`<path d="M15 23.400L48 18.400V57L31.500 47.500L15 57Z" fill="${pen}"/><path d="M7 17.800L45 11.600L57 4.500V22L45 16.800L7 22.600Z" fill="${pen}"/><path d="M29.200 25.500h4.600v6h6v4.600h-6V45h-4.600v-8.900h-6v-4.600h6Z" fill="${line}"/>`}

/* ---------- text fitting ---------- */
let ctx;const FF={serif:"'EB Garamond','EB Garamond Variable',Georgia,serif",sans:"'Montserrat','Montserrat Variable',Arial,sans-serif"};
function meas(t,size,fam,wt,it){ctx=ctx||document.createElement('canvas').getContext('2d');ctx.font=`${it?'italic ':''}${wt} ${size}px ${FF[fam]}`;return ctx.measureText(t).width}
function fit(t,{w,h,max,min=18,lh=1.04,fam='serif',wt=700,it=false,lines=9}){const paras=String(t||'').trim().split(/\s*\n\s*/).map(p=>p.split(/\s+/));let L;for(let s=max;s>=min;s-=2){L=[];let ok=true;for(const words of paras){let c='';for(const x of words){if(meas(x,s,fam,wt,it)>w)ok=false;const y=c?c+' '+x:x;if(meas(y,s,fam,wt,it)>w&&c){L.push(c);c=x}else c=y}L.push(c)}if(ok&&L.length<=lines&&L.length*s*lh<=h)return{s,L,H:L.length*s*lh,lh}}return{s:min,L,H:L.length*min*lh,lh}}
const text=(t,x,y,s,{fam='sans',wt=600,fill=C.white,a='start',it=false,ls=0}={})=>`<text x="${n(x)}" y="${n(y)}" font-family="${FF[fam]}" font-weight="${wt}" font-size="${s}"${it?' font-style="italic"':''} fill="${fill}" text-anchor="${a}"${ls?` letter-spacing="${ls}"`:''}>${esc(t)}</text>`;
const block=(f,x,y,o)=>f.L.map((l,i)=>text(l,x,y+f.s*.8+i*f.s*f.lh,f.s,{fam:'serif',wt:700,...o})).join('');
const place=(fn,x,y,w)=>{const[a,b,W]=fn.vb,k=w/W;return `<g transform="translate(${n(x-a*k)} ${n(y-b*k)}) scale(${n(k*1e4)/1e4})">${fn.s}</g>`};

/* ---------- photo layer ---------- */
function photo(d,W,H,fx=.7,fy=.5,fs=1){if(d.transparent)return '';
 if(d.photo){const z=d.zoom||1,iw=d.pw,ih=d.ph,k=Math.max(W/iw,H/ih)*z,w=iw*k,h=ih*k,px=(d.px??50)/100,py=(d.py??50)/100;return `<rect width="${W}" height="${H}" fill="${C.night}"/><image href="${d.photo}" x="${n((W-w)*px)}" y="${n((H-h)*py)}" width="${n(w)}" height="${n(h)}" preserveAspectRatio="none"/>`}
 const g=id(),r=id(),q=id(),R=Math.min(W,H)*.19*fs,cx=W*fx,cy=H*fy;
 return `<defs><linearGradient id="${g}" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#1A4A97"/><stop offset=".55" stop-color="#0D3478"/><stop offset="1" stop-color="${C.night}"/></linearGradient><radialGradient id="${r}" gradientUnits="userSpaceOnUse" cx="${cx}" cy="${cy}" r="${R*4}"><stop offset="0" stop-color="#9DB9EA" stop-opacity=".75"/><stop offset="1" stop-color="#9DB9EA" stop-opacity="0"/></radialGradient><linearGradient id="${q}" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#4C78C4"/><stop offset="1" stop-color="#16397A"/></linearGradient></defs>
<rect width="${W}" height="${H}" fill="url(#${g})"/><rect width="${W}" height="${H}" fill="url(#${r})"/><g fill="url(#${q})"><ellipse cx="${cx}" cy="${cy}" rx="${R*.8}" ry="${R}"/><path d="M${cx-R*.34} ${cy+R*.7}h${R*.68}v${R*.6}C${cx+R*1.5} ${cy+R*1.6} ${cx+R*2} ${cy+R*2.1} ${cx+R*2.1} ${H+4}H${cx-R*2.1}C${cx-R*2} ${cy+R*2.1} ${cx-R*1.5} ${cy+R*1.6} ${cx-R*.34} ${cy+R*1.3}Z"/></g>`}

/* ---------- the signature: the logo opened up, headline where the cross was ---------- */
function opened({x,y,w,yb,notch,k,lead,tilt=-5}){ // pole centre passes (x,y) at banner left
 const g=id(),b1=lead,b2=lead+w/k/Math.cos(tilt*Math.PI/180);const dy=Math.tan(tilt*Math.PI/180)*w;
 const tr=`translate(${x} ${y}) rotate(${tilt}) scale(${k}) translate(${-b1} 0)`,i=w*.034;
 return{banner:`<defs><linearGradient id="${g}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#000B2A"/><stop offset=".22" stop-color="${C.navy}"/><stop offset="1" stop-color="#001A4F"/></linearGradient></defs><path d="${pennant(x,y,w,yb,notch,y+dy)}" fill="url(#${g})"/><path d="${keyline(x,y,w,yb,notch,i,y+dy)}" fill="none" stroke="${C.gold}" stroke-width="${n(w*.0115)}"/>`,
 trumpet:`<g transform="${tr}">${trumpet('full',{b1,b2})}</g><g transform="${tr} translate(${b2+332} 0) scale(1.15) rotate(9.870) translate(-897 -254)">${RAYS.map(r=>`<path d="${r}" fill="${C.light}"/>`).join('')}</g>`,dy,i}}
const corner=(x,y,w,g='dark')=>place(LOGO.wordmark('flat',g,{}),x,y,w);
const scrim=(W,H,y,o=.75)=>{const g=id();return `<defs><linearGradient id="${g}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="${C.night}" stop-opacity="0"/><stop offset="1" stop-color="${C.night}" stop-opacity="${o}"/></linearGradient></defs><rect y="${y}" width="${W}" height="${H-y}" fill="url(#${g})"/>`};

const T={};
T.thumbnail={name:'YouTube thumbnail',W:1280,H:720,fields:['sphere','headline'],photo:1,draw(d){const b=opened({x:64,y:172,w:560,yb:690,notch:72,k:.42,lead:190});const f=fit(d.headline,{w:470,h:330,max:132,lines:4,lh:.96});const y=262+(330-f.H)/2;
 return photo(d,1280,720,.76,.42,1.1)+b.banner+b.trumpet+(d.sphere?text(d.sphere,344,240,32,{wt:700,fill:C.light,a:'middle'}):'')+block(f,344,y,{a:'middle'})+(d.transparent?'':`<path d="M1066 0H1254V86H1066Z" fill="${C.navy}"/>`+corner(1086,22,148))}};
T.reel={name:'Reel, Short or TikTok cover',W:1080,H:1920,fields:['sphere','headline'],photo:1,draw(d){const b=opened({x:110,y:960,w:720,yb:1600,notch:92,k:.52,lead:170});const f=fit(d.headline,{w:590,h:400,max:150,lines:4,lh:.98});const y=1062+(420-f.H)/2;
 return photo(d,1080,1920,.5,.345,1.15)+(d.transparent?'':scrim(1080,1920,1100,.8))+b.banner+b.trumpet+(d.sphere?text(d.sphere,470,1050,38,{wt:700,fill:C.light,a:'middle'}):'')+block(f,470,y,{a:'middle'})+(d.transparent?'':`<g transform="translate(0 620) scale(1 -1)">${scrim(1080,620,0,.92)}</g>`+corner(412,272,256))}};
T.scripture={name:'Scripture card',W:1080,H:1350,fields:['headline','reference'],draw(d){const g=id(),f=fit(d.headline,{w:840,h:560,max:96,wt:500,it:true,lh:1.16,lines:9});const y=430+(520-f.H)/2;
 return `<defs><radialGradient id="${g}" cx=".5" cy=".3" r=".9"><stop offset="0" stop-color="#0A2C69"/><stop offset=".6" stop-color="${C.navy}"/><stop offset="1" stop-color="${C.night}"/></radialGradient></defs><rect width="1080" height="1350" fill="url(#${g})"/>`+place(LOGO.emblem('full','dark',{}),362,92,370)+block(f,540,y,{wt:500,it:true,a:'middle'})+text(d.reference||'',540,1052,38,{wt:600,fill:C.light,a:'middle'})
 +`<g transform="translate(-5 282)">${crown('flat','dark',{})}</g>`+text('The Herald',540,1268,28,{wt:600,a:'middle'})}};
T.heard={name:'What I heard card',W:1080,H:1350,fields:['headline','reference'],draw(d){const f=fit(d.headline,{w:600,h:600,max:112,wt:600,lh:1.06,lines:8});const y=392+(610-f.H)/2;const b=opened({x:100,y:200,w:740,yb:1280,notch:104,k:.42,lead:170,tilt:-4});
 return `<rect width="1080" height="1350" fill="${C.gold}"/>`+b.banner+b.trumpet+text('What I heard',470,330,34,{wt:700,fill:C.light,a:'middle'})+block(f,470,y,{wt:600,a:'middle'})+text(d.reference||'',470,1090,30,{wt:600,fill:C.light,a:'middle'})}};
T.reflection={name:'Reflection card',W:1080,H:1350,fields:['headline','reference'],draw(d){const f=fit(d.headline,{w:880,h:760,max:100,fam:'sans',wt:600,lh:1.22,lines:10});
 return `<rect width="1080" height="1350" fill="${C.white}"/><g transform="translate(560 860) scale(.9)" opacity="1"><path d="M426 47A377 377 0 1 0 426.100 47" fill="none" stroke="${C.mist}" stroke-width="44"/></g>`+block(f,100,120,{fam:'sans',wt:600,fill:C.navy})+text(d.reference||'',100,1100,34,{wt:600,fill:C.bronze})+corner(100,1168,300,'light')}};
T.intro={name:'Introduction card',W:1080,H:1350,fields:['sphere','headline'],draw(d){const b=opened({x:96,y:232,w:690,yb:1090,notch:96,k:.4,lead:190}),f=fit(d.headline,{w:580,h:560,max:104,wt:700,lh:1.04,lines:7});const y=424+(500-f.H)/2;const g=id(),t=HERALD_OUTLINES.tag;
 return `<defs><radialGradient id="${g}" cx=".6" cy=".3" r=".95"><stop offset="0" stop-color="#0A2C69"/><stop offset=".6" stop-color="${C.navy}"/><stop offset="1" stop-color="${C.night}"/></radialGradient></defs><rect width="1080" height="1350" fill="url(#${g})"/>`+b.banner.replaceAll('#000B2A','#062358').replaceAll('#001A4F','#124193').replaceAll(C.navy,'#0A2F73')+b.trumpet+text(d.sphere||'',441,366,34,{wt:700,fill:C.light,a:'middle'})+block(f,441,y,{a:'middle'})+corner(96,1142,330)+`<path transform="translate(96 1278) scale(${n(760/t.w*1e3)/1e3})" d="${t.d}" fill="${C.light}"/>`}};
T.story={name:'New video story',W:1080,H:1920,fields:['headline','when'],draw(d){const g=id(),f=fit(d.headline,{w:820,h:420,max:140,lh:1,lines:4});
 return `<defs><linearGradient id="${g}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="${C.night}"/><stop offset=".55" stop-color="#062358"/><stop offset="1" stop-color="${C.navy}"/></linearGradient></defs><rect width="1080" height="1920" fill="url(#${g})"/><g transform="translate(62 290) scale(.77)">${emblem('full','dark')}</g>`+block(f,540,1070,{a:'middle'})+`<path d="M140 ${n(1070+f.H+60)}H940" stroke="${C.gold}" stroke-width="3"/>`+text(d.when||'',540,1070+f.H+128,44,{wt:600,fill:C.light,a:'middle'})+corner(390,1620,300)}};
T.lower={name:'Lower third',W:1920,H:1080,fields:['name','role'],alpha:1,draw(d){const a=meas(d.name||'',56,'serif',700),b=meas(d.role||'',28,'sans',600),w=Math.max(a,b,300)+250,x=96,y=836,h=132,nt=46;
 return `<path d="M${x} ${y}H${n(x+w)}L${n(x+w-nt)} ${y+h/2}L${n(x+w)} ${y+h}H${x}Z" fill="${C.navy}"/><path d="M${x+8} ${y+9}H${n(x+w-19)}L${n(x+w-nt-10)} ${y+h/2}L${n(x+w-19)} ${y+h-9}H${x+8}Z" fill="none" stroke="${C.gold}" stroke-width="3"/><g transform="translate(${x+26} ${y+22}) scale(.0745)">${emblem('flat','dark',{parts:{}})}</g>`+text(d.name||'',x+138,y+63,56,{fam:'serif',wt:700})+text(d.role||'',x+139,y+104,28,{wt:600,fill:C.light})}};
T.endscreen={name:'End screen',W:1920,H:1080,fields:['headline'],draw(d){const g=id();const f=fit(d.headline,{w:1500,h:130,max:96,lines:1});
 const slot=(x,t)=>`<rect x="${x}" y="330" width="612" height="345" fill="${C.night}" stroke="${C.gold}" stroke-width="4"/>`+text(t,x+306,736,32,{wt:600,fill:C.light,a:'middle'});
 return `<defs><linearGradient id="${g}" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#0A2C69"/><stop offset=".6" stop-color="${C.navy}"/><stop offset="1" stop-color="${C.night}"/></linearGradient></defs><rect width="1920" height="1080" fill="url(#${g})"/>`+block(f,160,150,{})+slot(160,'Latest video')+slot(820,'Chosen for you')+`<circle cx="1630" cy="502" r="148" fill="${C.night}" stroke="${C.gold}" stroke-width="10"/>`+text('Subscribe',1630,736,32,{wt:600,fill:C.light,a:'middle'})+place(LOGO.horizontal('full','dark',{}),150,836,500)}};
const art=(W,H,name,body)=>({name,W,H,fields:[],draw(){const g=id();return `<defs><radialGradient id="${g}" cx=".5" cy=".45" r=".8"><stop offset="0" stop-color="#0A2C69"/><stop offset=".55" stop-color="${C.navy}"/><stop offset="1" stop-color="${C.night}"/></radialGradient></defs><rect width="${W}" height="${H}" fill="url(#${g})"/>`+body()}});
T.avatar=art(1080,1080,'Profile picture',()=>`<g transform="translate(102 226) scale(.7)">${emblem('full','dark')}</g>`);
T.square=art(3000,3000,'Podcast and playlist cover',()=>place(LOGO.primary('full','dark',{}),330,420,2340));
const wide=(lw,cx,cy)=>{const h=lw*440/1560;return place(LOGO.horizontal('full','dark',{}),cx-lw/2,cy-h/2,lw)};
T.ytbanner=art(2560,1440,'YouTube channel banner',()=>{const t=HERALD_OUTLINES.tag;return wide(1040,1280,672)+`<path transform="translate(${1280-430} 872) scale(${860/t.w})" d="${t.d}" fill="${C.light}"/>`});
T.xheader=art(1500,500,'X header',()=>wide(860,820,225)+((t)=>`<path transform="translate(${820-340} 408) scale(${680/t.w})" d="${t.d}" fill="${C.light}"/>`)(HERALD_OUTLINES.tag));
T.facebook=art(1640,624,'Facebook cover',()=>wide(900,820,262)+((t)=>`<path transform="translate(${820-360} 462) scale(${720/t.w})" d="${t.d}" fill="${C.light}"/>`)(HERALD_OUTLINES.tag));
T.letterhead={name:'Letterhead',W:1240,H:1754,fields:[],draw(){return `<rect width="1240" height="1754" fill="#fff"/>`+place(LOGO.horizontal('full','light',{}),96,84,420)+`<path d="${pennant(1040,0,104,250,26)}" fill="${C.navy}"/><path d="${keyline(1040,0,104,250,26,8)}" fill="none" stroke="${C.gold}" stroke-width="3"/><path d="${cross(1092,88,84,58,11)}" fill="${C.gold}"/><path d="M96 1640H1144" stroke="${C.gold}" stroke-width="2"/>`+text('The Herald is a Rehoflames platform',96,1682,20,{wt:600,fill:C.navy})+text('God’s perspective on every sphere of life',1144,1682,20,{wt:500,fill:C.navy,a:'end'})}};

const SAMPLE={intro:{sphere:'The function of The Herald',headline:'Sit with\nthe Lord.\nLearn of Him.\nCommunicate\nHis ways.'},thumbnail:{sphere:'Money',headline:'What is enough?'},reel:{sphere:'Family',headline:'Before you answer them'},
 scripture:{headline:'Cry aloud, spare not, lift up thy voice like a trumpet.',reference:'Isaiah 58:1, KJV'},heard:{headline:'Type the words the convenor received here',reference:'Date, place'},
 reflection:{headline:'Type the convenor’s own reflection here, in everyday words.',reference:'Name, episode title'},
 story:{headline:'God at the office',when:'New video, Friday 7pm'},lower:{name:'Convenor’s Name',role:'Convenor, The Herald'},endscreen:{headline:'Keep listening'}};
const render=(k,d={})=>{const t=T[k];return svg([0,0,t.W,t.H],t.draw({...SAMPLE[k],...d}))};
const logo=(k,m='full',g='light',o={})=>{const l=LOGO[k](m,g,o);return svg(l.vb,l.s)};
return{C,T,SAMPLE,LOGO,render,logo,icon,emblem,trumpet,svg,wordmark,tagline,crown,pennant,keyline,cross,AX,RAYS,place,geo,opened,text,esc,fit,photo,paths:{THE,word,CROWN,LET}}})();
if(typeof window!=='undefined')window.Herald=Herald;
