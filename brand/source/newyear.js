// New Year cards: the emblem is the zero of the year. node newyear.js
const L=require('./lib.js'),path=require('path'),O=path.join(__dirname,'../templates/cards');
const draw=(W,Hh)=>{const H=Herald,C=H.C,tall=Hh>1400,fs=tall?610:468,k=tall?.512:.393;
 const box=(d)=>{const s=document.createElementNS('http://www.w3.org/2000/svg','svg');s.innerHTML=d;document.body.append(s);const b=s.firstElementChild.getBBox();s.remove();return b};
 const dg=(c,x,y)=>{const t=`<text font-family="EB Garamond" font-weight="700" font-size="${fs}" style="font-variant-numeric:lining-nums" x="0" y="0">${c}</text>`;const cv=document.createElement('canvas').getContext('2d');cv.font=`700 ${fs}px "EB Garamond"`;cv.fontVariantNumeric='lining-nums';const m=cv.measureText(c);return{w:m.actualBoundingBoxRight+m.actualBoundingBoxLeft,h:m.actualBoundingBoxAscent,s:(x,y)=>t.replace('x="0" y="0"',`x="${x+m.actualBoundingBoxLeft}" y="${y}" fill="url(#gd)"`)}};
 const two=dg('2'),sev=dg('7'),ring=377*2*k,gap=fs*.045,x0=(W-two.w-gap-1195*k)/2,top=tall?640:372,b1=top+two.h+ (ring-two.h)/2,cx2=x0+two.w/2,ex=x0+two.w+gap;
 const b2=b1+two.h+fs*.15,x7=ex+ring/2-sev.w/2;
 const cb=box(`<path d="${H.paths.CROWN}"/>`),cw=two.w*.62,ck=cw/cb.width,cy=b1-two.h-fs*.035-cb.height*ck;
 const hs=tall?128:104,vs=tall?60:48,vy=tall?b2+150:b2+92;
 return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${W} ${Hh}"><defs><linearGradient id="bg" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="${C.night}"/><stop offset=".5" stop-color="#03205C"/><stop offset="1" stop-color="#0F3E90"/></linearGradient><radialGradient id="dawn" gradientUnits="userSpaceOnUse" cx="540" cy="${Hh+(tall?330:430)}" r="820"><stop offset=".38" stop-color="#FBDD83" stop-opacity=".8"/><stop offset=".47" stop-color="#E0A52B" stop-opacity=".34"/><stop offset=".68" stop-color="#E0A52B" stop-opacity=".1"/><stop offset="1" stop-color="#E0A52B" stop-opacity="0"/></radialGradient><linearGradient id="gd" x1="0" y1="0" x2=".5" y2="1"><stop offset="0" stop-color="#FFEFB0"/><stop offset=".45" stop-color="#F0BC42"/><stop offset="1" stop-color="#C98E1C"/></linearGradient></defs><rect width="${W}" height="${Hh}" fill="url(#bg)"/><rect width="${W}" height="${Hh}" fill="url(#dawn)"/>`
 +H.text('Happy New Year',540,tall?430:206,hs,{fam:'serif',wt:700,a:'middle'})
 +`<path transform="translate(${cx2-cw/2-cb.x*ck} ${cy-cb.y*ck}) scale(${ck})" d="${H.paths.CROWN}" fill="${C.light}" fill-rule="evenodd"/>`
 +two.s(x0,b1)+two.s(x0,b2)+sev.s(x7,b2)
 +`<g transform="translate(${ex-49*k} ${b1-two.h/2-424*k}) scale(${k})">${H.emblem('full','dark')}</g>`
 +['Thou crownest the year','with thy goodness.'].map((z,i)=>H.text(z,540,vy+i*vs*1.16,vs,{fam:'serif',wt:500,it:true,a:'middle'})).join('')
 +H.text('Psalm 65:11 (KJV)',540,vy+vs*1.16+(tall?62:50),tall?32:27,{wt:600,fill:'#fff',a:'middle'})
 +H.place(H.LOGO.wordmark('flat','dark',{}),540-(tall?130:95),tall?190:48,tall?260:190)+'</svg>'};
(async()=>{const{b,p}=await L.open();for(const[w,h,n]of[[1080,1350,'post'],[1080,1920,'story']])await L.shot(p,await p.evaluate(`(${draw})(${w},${h})`),w,h,`${O}/herald-new-year-2027-${n}.png`);await b.close()})()
