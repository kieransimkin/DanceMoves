import {createDanceMoves} from '../../lib/index.mjs';

const urls = new Map();
const audio = document.querySelector('audio');
const status = document.querySelector('#status');
const runtime = createDanceMoves({root:document.querySelector('main')});

// A silent PCM source supplies a reproducible media clock without any music.
const data = new ArrayBuffer(44+8000*2*8);
const wav = new DataView(data);
for (const [offset,text] of [[0,'RIFF'],[8,'WAVEfmt '],[36,'data']]) {
  for (let i=0;i<text.length;i++) wav.setUint8(offset+i,text.charCodeAt(i));
}
for (const [offset,value] of [[4,data.byteLength-8],[16,16],[24,8000],[28,16000],[40,data.byteLength-44]]) {
  wav.setUint32(offset,value,true);
}
for (const [offset,value] of [[20,1],[22,1],[32,2],[34,16]]) wav.setUint16(offset,value,true);
audio.src = URL.createObjectURL(new Blob([data],{type:'audio/wav'}));

async function tile(path,width,height,background) {
  const canvas=document.createElement('canvas');
  canvas.width=width;
  canvas.height=height;
  const context=canvas.getContext('2d');
  context.fillStyle=background;
  context.beginPath();
  context.roundRect(0,0,width,height,Math.min(width,height)/3);
  context.fill();
  const blob=await new Promise(resolve=>canvas.toBlob(resolve,'image/png'));
  const hash=new Uint8Array(await crypto.subtle.digest('SHA-256',await blob.arrayBuffer()));
  urls.set(path,URL.createObjectURL(blob));
  return {path,sha256:Array.from(hash,b=>b.toString(16).padStart(2,'0')).join('')};
}

const [body,arm,head]=await Promise.all([
  tile('body.png',76,88,'#d28a48'),tile('arm.png',23,68,'#8cc8a6'),tile('head.png',58,49,'#f4d897')
]);
const swing=amount=>({keys:[{time:0,value:0,ease:'smoothstep'},{time:.5,value:amount,ease:'smoothstep'},
  {time:1,value:0,ease:'smoothstep'},{time:1.5,value:-amount,ease:'smoothstep'},{time:2,value:0}]});
const dancer=runtime.riggedSprites.animate({
  id:'two-arm-rig', target:'canvas', audio, viewBox:[0,0,400,300], resolveAsset:asset=>urls.get(asset.path),
  mapTime:seconds=>seconds%2,
  layers:[{
    type:'rigged-sprite', id:'actor', position:[200,148], x:swing(42),
    bones:[
      {id:'torso',rotation:swing(6)}, {id:'face',parent:'torso',offset:[0,-58],rotation:swing(-12)},
      {id:'left-arm',parent:'torso',offset:[-35,-20],rotation:swing(70)},
      {id:'right-arm',parent:'torso',offset:[35,-20],rotation:swing(-70)}
    ],
    parts:[
      {bone:'left-arm',asset:arm,pivot:[11,11]}, {bone:'right-arm',asset:arm,pivot:[11,11]},
      {bone:'torso',asset:body,pivot:[38,36]}, {bone:'face',asset:head,pivot:[29,26]}
    ]
  }]
});
await dancer.ready;
status.textContent='Play or seek the silent test clock to move the rig.';
window.addEventListener('pagehide',event=>{
  if(event.persisted)return;
  runtime.destroy();
  for(const url of urls.values())URL.revokeObjectURL(url);
  URL.revokeObjectURL(audio.src);
});
