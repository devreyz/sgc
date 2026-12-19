const fs=require('fs'),sharp=require('sharp');
const src=name=>'public/assets/sinorb/'+name+'.svg';
const png=(name,size)=>sharp(src(name),{density:300}).resize(size,size,{fit:'contain',background:'#00000000'}).png().toBuffer();
(async()=>{
 for(const mode of ['light','dark']){
  const variant=mode==='light'?'campo':'noturno';
  fs.writeFileSync('public/assets/sgc-mark-'+mode+'.png',await png('si-'+variant,256));
  fs.writeFileSync('public/assets/sgc-brand-'+mode+'.png',await png('icone',512));
  for(const n of [192,512])fs.writeFileSync('public/assets/icons/campo-'+mode+'-'+n+'.png',await png('adaptavel',n));
 }
 for(const n of [16,32,64,180,192,512]){
  const icon=await png(n<=32?'favicon':'icone',n);
  fs.writeFileSync('public/assets/favicon-'+n+'.png',icon);
  if(n<=32)fs.writeFileSync('public/assets/favicon-dark-'+n+'.png',icon);
  if(n===32){
   const head=Buffer.from('00000100010020200000010020000000000016000000','hex');
   head.writeUInt32LE(icon.length,14);
   for(const path of ['public/assets/favicon.ico','public/favicon.ico'])fs.writeFileSync(path,Buffer.concat([head,icon]));
  }
 }
 for(const n of [48,72,96,128,192,256,512])await sharp(src('icone')).resize(n).webp({lossless:true}).toFile('public/assets/icons/icon-'+n+'.webp');
 fs.writeFileSync('public/assets/sgc-symbol.png',await png('si-campo',512));
 await sharp(src('sinorb-campo')).webp({lossless:true}).toFile('public/assets/logo-horizontal.webp');
 await sharp({create:{width:1200,height:630,channels:3,background:'#0a3c30'}}).composite([{input:await sharp(src('sinorb-noturno')).resize(710).png().toBuffer()}]).webp({quality:96}).toFile('public/assets/og-sgc.webp');
})().catch(e=>{console.error(e);process.exitCode=1});
