import test from 'node:test';
import assert from 'node:assert/strict';
import vm from 'node:vm';
import fs from 'node:fs';

function effect() {
  const window = { DanceMoves: {} };
  vm.runInNewContext(fs.readFileSync('assets/dance-moves-effects.js','utf8'), {window,CustomEvent:class {},document:{dispatchEvent(){}}});
  return window.DanceMovesEffects.juliaFractal;
}
test('Julia is optional without WebGL', () => {
  assert.equal(effect()({getContext:()=>null}), null);
});
test('Julia seeks deterministically, limits work and releases resources', () => {
  const calls = {}, listeners = new Map();
  const gl = new Proxy({
    createProgram:()=>({}), getProgramParameter:()=>true, isContextLost:()=>false,
    getUniformLocation:(_,key)=>key, uniform1f:(k,v)=>calls[k]=v,
    uniform2f:(k,x,y)=>calls[k]=[x,y]
  }, {get:(target,key)=>target[key] ?? (()=>{})});
  const renderer = effect()({getContext:()=>gl,addEventListener:(k,v)=>listeners.set(k,v),
    removeEventListener:k=>listeners.delete(k)});
  const frame = {center:[0,0],orbitRadius:.5,phase:.25,iterations:999};
  renderer.render(frame);
  assert.equal(calls.count,128);
  assert.equal(calls.c[1],.5);
  renderer.render({phase:.75,center:[0,0],orbitRadius:.5});
  assert.equal(calls.c[1],-.5);
  listeners.get('webglcontextlost')({preventDefault(){}});
  assert.equal(renderer.render(),false);
  listeners.get('webglcontextrestored')();
  assert.equal(renderer.render(frame),true);
  assert.equal(calls.c[1],.5);
  renderer.destroy();
  assert.equal(renderer.render(),false);
  assert.equal(listeners.size,0);
});
