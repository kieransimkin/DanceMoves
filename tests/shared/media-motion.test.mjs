import test from 'node:test';
import assert from 'node:assert/strict';
import {installMediaMotion} from '../../src/media-motion.mjs';

function mount() {
  let dispose, preference, next, watch, listener;
  const events={}, reduced={matches:false}, values=new Map();
  const element={tagName:'AUDIO',isConnected:true,currentTime:3,
    style:{setProperty:(k,v)=>values.set(k,v),removeProperty:k=>values.delete(k)},
    setAttribute:(k,v)=>values.set(k,v),removeAttribute:k=>values.delete(k)};
  const player={getPlayerState:()=>1,getCurrentTime:()=>6,
    addEventListener(k,f){listener=f},removeEventListener(){listener=null}};
  const host={document:{body:{nodeType:1,matches:()=>false,querySelectorAll:()=>[]}},
    matchMedia:()=>reduced, requestAnimationFrame(f){next=f;return 1},cancelAnimationFrame(){next=null},
    IntersectionObserver:class {constructor(f){watch=f} unobserve(){} disconnect(){}},
    MutationObserver:class {observe(){} disconnect(){}},
    YT:{get:()=>player,Player:class {constructor(){throw Error('duplicate owner')}}}};
  const scope={window:{setTimeout:f=>f()},listen(doc,k,f){events[k]=f},
    addMediaListener(m,f){preference=f},onDispose(f){dispose=f}};
  const motion=installMediaMotion(scope,{currentTick:()=>20},host,new WeakMap());
  return {element,values,motion,dispose,player,listener:()=>listener,
    fire:type=>events[type]({type,target:element}),frame:()=>next(),
    reduce(value){reduced.matches=value;preference()},
    show(){watch([{target:element,isIntersecting:true}])}};
}
test('independent playback follows seeks and yields to mapped time',()=>{
  const m=mount();
  m.fire('playing');
  assert.equal(m.motion.time(),3);
  assert.ok(Number.isNaN(m.motion.time({activePlayer:m.element,paused:false})));
  m.element.currentTime=8;
  m.frame();
  assert.equal(m.values.get('--dm-media-seconds'),'8');
  m.reduce(true);
  assert.equal(m.values.size,0);
  m.reduce(false);
  assert.equal(m.values.get('--dm-media-phase'),'0.25');
  m.fire('pause');
  assert.ok(Number.isNaN(m.motion.time()));
  assert.equal(m.values.size,0);
  m.dispose();
});
test('existing YouTube owner is reused and detached',async()=>{
  const m=mount();
  Object.assign(m.element,{id:'video',tagName:'IFRAME',src:'https://www.youtube.com/embed/abcdefghijk?enablejsapi=1'});
  m.show();
  await Promise.resolve();
  assert.equal(m.motion.time(),6);
  m.listener()({target:m.player,data:2});
  assert.equal(m.values.size,0);
  m.dispose();
  assert.equal(m.listener(),null);
});
