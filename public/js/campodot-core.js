(()=>{

'use strict';
const alphabet='0123456789ABCDEFGHJKMNPQRSTVWXYZ', SMALL=.47, LARGE=.83, ANCHOR=1.15, anchors=[[2.5,2.5],[26,2.5],[2.5,26],[19,19]], slots=[];
for(const [r,n] of [[8,4],[13,6],[18,8],[23,10]])for(let i=0;i<n;i++){const a=(i+.5)*Math.PI/(2*n);slots.push([r*Math.cos(a),r*Math.sin(a)]);}
function bits(n,len){return Array.from({length:len},(_,i)=>(n>>(len-1-i))&1)}
function num(b){return b.reduce((n,x)=>n*2+x,0)}
function crc(b){let c=0;for(const bit of b){const mix=((c>>7)&1)^bit;c=(c<<1)&255;if(mix)c^=7;}return c;}
function encode(s){if(s.length!==4||[...s].some(c=>!alphabet.includes(c)))throw Error('Informe quatro caracteres do alfabeto indicado.');const b=[...s].flatMap(c=>bits(alphabet.indexOf(c),5));return [...b,...bits(crc(b),8)];}
function colorMask(d,t,minGreen=40,minBlueGap=13){
 const mask=new Uint8Array(d.length/4);
 for(let i=0;i<mask.length;i++){const r=d[i*4],g=d[i*4+1],b=d[i*4+2],mx=Math.max(r,g,b);if(d[i*4+3]>100&&g>minGreen&&g-b>minBlueGap&&(g-b)/Math.max(1,mx)>t&&(r-b)/Math.max(1,mx)>t*.48&&r>g*.48&&r<g*1.21)mask[i]=1;}
 return mask;
}

function luminance(d,i){return (54*d[i]+183*d[i+1]+19*d[i+2])>>8;}
function areaMean(integral,stride,left,top,right,bottom){
 return (integral[bottom*stride+right]-integral[bottom*stride+left]-integral[top*stride+right]+integral[top*stride+left])/((bottom-top)*(right-left));
}

function localContrastMask(d,w,h){
 const radius=Math.max(6,Math.min(36,Math.round(Math.min(w,h)*.055)));
 const stride=w+1, integral=new Uint32Array(stride*(h+1));
 const gray=new Uint8Array(w*h), mask=new Uint8Array(w*h);
 // An integral image measures each pixel against its own surroundings, including inside shadows.
 for(let y=0;y<h;y++){
   const row=(y+1)*stride;
   let sum=0;
   for(let x=0;x<w;x++){
     const i=y*w+x;
     gray[i]=d[i*4+3]>100?luminance(d,i*4):255;
     sum+=gray[i];
     integral[row+x+1]=integral[row-stride+x+1]+sum;
   }
 }
 for(let y=0;y<h;y++){
   const top=Math.max(0,y-radius),bottom=Math.min(h,y+radius+1);
   const band=Math.max(1,Math.floor(radius/3));
   const bandTop=Math.max(0,y-band),bandBottom=Math.min(h,y+band+1);
   for(let x=0;x<w;x++){
     const left=Math.max(0,x-radius),right=Math.min(w,x+radius+1);
     const mean=areaMean(integral,stride,left,top,right,bottom);
     const i=y*w+x;
     if(mean-gray[i]<Math.max(4,mean*.13))continue;
     // Suppress shadow edges by checking contrast along both axes as well.
     const horizontal=areaMean(integral,stride,left,bandTop,right,bandBottom);
     const vertical=areaMean(integral,stride,Math.max(0,x-band),top,Math.min(w,x+band+1),bottom);
     if(Math.min(horizontal,vertical)-gray[i]>=Math.max(3,mean*.08))mask[i]=1;
   }
 }
 return mask;
}

function components(mask,w,h,roundOnly=false){
 const queue=new Int32Array(w*h),out=[];
 for(let k=0;k<mask.length;k++){if(!mask[k])continue;let end=1,start=0,sx=0,sy=0,minx=w,maxx=0,miny=h,maxy=0;queue[0]=k;mask[k]=0;
 while(start<end){const j=queue[start++],x=j%w,y=(j/w)|0;sx+=x;sy+=y;minx=Math.min(minx,x);maxx=Math.max(maxx,x);miny=Math.min(miny,y);maxy=Math.max(maxy,y);
 if(x>0&&mask[j-1]){mask[j-1]=0;queue[end++]=j-1;}if(x<w-1&&mask[j+1]){mask[j+1]=0;queue[end++]=j+1;}if(y>0&&mask[j-w]){mask[j-w]=0;queue[end++]=j-w;}if(y<h-1&&mask[j+w]){mask[j+w]=0;queue[end++]=j+w;}}
 const bw=maxx-minx+1,bh=maxy-miny+1;
 if(end>=4&&end<w*h*.03&&Math.max(bw,bh)/Math.min(bw,bh)<(roundOnly?2.8:4)&&end/(bw*bh)>(roundOnly?.47:.29))out.push({x:sx/end,y:sy/end,a:end});}
 return out.sort((a,b)=>b.a-a.a).slice(0,140);
}
function solve(A,b){const n=b.length;for(let i=0;i<n;i++){let p=i;for(let j=i+1;j<n;j++)if(Math.abs(A[j][i])>Math.abs(A[p][i]))p=j;[A[i],A[p]]=[A[p],A[i]];[b[i],b[p]]=[b[p],b[i]];const v=A[i][i];if(Math.abs(v)<1e-9)return null;for(let k=i;k<n;k++)A[i][k]/=v;b[i]/=v;for(let j=0;j<n;j++)if(j!==i){const f=A[j][i];for(let k=i;k<n;k++)A[j][k]-=f*A[i][k];b[j]-=f*b[i];}}return b;}
function homography(src,dst){const A=[],b=[];for(let i=0;i<src.length;i++){const [u,v]=src[i],{x,y}=dst[i];A.push([u,v,1,0,0,0,-x*u,-x*v],[0,0,0,u,v,1,-y*u,-y*v]);b.push(x,y);}if(src.length===4)return solve(A,b);const M=Array.from({length:8},()=>Array(8).fill(0)),v=Array(8).fill(0);for(let i=0;i<A.length;i++)for(let j=0;j<8;j++){v[j]+=A[i][j]*b[i];for(let k=0;k<8;k++)M[j][k]+=A[i][j]*A[i][k];}return solve(M,v);}
function project(H,u,v){const d=H[6]*u+H[7]*v+1;return [(H[0]*u+H[1]*v+H[2])/d,(H[3]*u+H[4]*v+H[5])/d];}
function scale(H,u,v){const p=project(H,u,v),x=project(H,u+.05,v),y=project(H,u,v+.05);return Math.abs((x[0]-p[0])*(y[1]-p[1])-(x[1]-p[1])*(y[0]-p[0]))/.0025;}
function* permutations(a,k,used=[]){if(k===0){yield used;return;}for(const p of a)if(!used.includes(p))yield* permutations(a,k-1,[...used,p]);}
function nearest(H,pts,refs,tol){const taken=new Set(refs),found=[];let error=0;for(const [u,v] of slots){const [x,y]=project(H,u,v),sc=scale(H,u,v);if(!Number.isFinite(sc)||sc<2.5||!Number.isFinite(x+y))return null;let best=null,dist=Infinity;for(const p of pts){if(taken.has(p))continue;const d=((p.x-x)**2+(p.y-y)**2)/sc;if(d<dist){dist=d;best=p;}}if(!best||dist>tol*tol)return null;taken.add(best);found.push(best);error+=Math.sqrt(dist);}return {found,error};}
function decodePoints(pts){
 if(pts.length<32)return {ok:false};const matches=[];
 // The largest blobs are normally anchors. A second pool handles distant anchors under tilt.
 const pool=pts.slice(0,9);for(const refs of permutations(pool,4)){
 let H=homography(anchors,refs);if(!H)continue;
 const denominators=[...anchors,...slots].map(([u,v])=>H[6]*u+H[7]*v+1);if(denominators.some(d=>d<.2)||Math.max(...denominators)/Math.min(...denominators)>5)continue;
 const sizes=anchors.map(([u,v],i)=>refs[i].a/scale(H,u,v));let mean=sizes.reduce((a,b)=>a+b,0)/4;
 if(!Number.isFinite(mean)||mean<1.7||mean>7.5||sizes.some(a=>Math.abs(a/mean-1)>.6))continue;
 let match=nearest(H,pts,refs,1.1);if(!match)continue;
 const refined=homography([...anchors,...slots],[...refs,...match.found]);if(refined){const next=nearest(refined,pts,refs,.75);if(next&&next.error<match.error){H=refined;match=next;}}
 if(match.error/slots.length>.43)continue;
 mean=anchors.reduce((a,[u,v],i)=>a+refs[i].a/scale(H,u,v),0)/4;
 const ratios=slots.map(([u,v],i)=>match.found[i].a/scale(H,u,v)/mean);
 const small=(SMALL/ANCHOR)**2,large=(LARGE/ANCHOR)**2;
 // Use nominal sizes with bounded threshold variants for print/blur; CRC and geometry still required.
 for(const threshold of [(small+large)/2,.30,.39,.26,.44]){
 const payload=ratios.map(r=>+(r>threshold));const delta=ratios.map((r,i)=>Math.abs(r-(payload[i]?large:small)));
 if(delta.some(d=>d>.25)||delta.reduce((a,b)=>a+b,0)/28>.12)continue;
 const data=payload.slice(0,20),check=num(payload.slice(20));if(crc(data)!==check)continue;
 let code='';for(let i=0;i<20;i+=5)code+=alphabet[num(data.slice(i,i+5))];
 const px=Math.sqrt(scale(H,12,12));matches.push({code,error:match.error+delta.reduce((a,b)=>a+b,0)*4,px,H});
 }
 }
 matches.sort((a,b)=>a.error-b.error);if(!matches.length)return {ok:false};if(matches.some(m=>m.code!==matches[0].code&&m.error<matches[0].error+1.4))return {ok:false,ambiguous:true};return {ok:true,...matches[0],points:pts.length};
}
function decode(c){
 const w=c.width,h=c.height,d=c.getContext('2d',{willReadFrequently:true}).getImageData(0,0,w,h).data;
 const modes=[() => colorMask(d,.17), () => colorMask(d,.16,18,6), () => localContrastMask(d,w,h), () => colorMask(d,.105), () => colorMask(d,.23)];
 let max=0;
 for(const [index,mask] of modes.entries()){
   const pts=components(mask(),w,h,index===2);
   max=Math.max(max,pts.length);
   const result=decodePoints(pts);
   if(result.ok)return result;
   if(result.ambiguous)return {ok:false,ambiguous:true,points:max};
 }
 let light=0,samples=0;
 for(let i=0;i<d.length;i+=256){light+=luminance(d,i);samples++;}
 return {ok:false,points:max,lowLight:light/Math.max(1,samples)<85};
}


globalThis.CampoDotDecoder=Object.freeze({decode,encode});
})();
