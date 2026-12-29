import assert from 'node:assert/strict';
import test from 'node:test';
import {compileRiggedSpriteLayer, drawRiggedSpritePose, sampleRiggedSpriteLayer} from '../../src/rigged-sprite.mjs';

const asset = {path:'test.png',sha256:'f'.repeat(64)};
const alternate = {path:'test-closed.png',sha256:'e'.repeat(64)};
const rig = {
  type:'rigged-sprite',id:'test',position:[25.25,80],start_seconds:1,end_seconds:5,
  x:{keys:[{time:1,value:0,ease:'hold'},{time:2,value:12,ease:'smoothstep'},{time:4,value:28}]},
  bones:[{id:'child',parent:'body',offset:[0,-10],rotation:-12},{id:'body',rotation:90}],
  parts:[{bone:'child',asset,pivot:[3,5],variants:{closed:alternate},variant_keys:[{time:3,variant:'closed'}]},
         {bone:'body',asset}],
  facing_keys:[{time:2,facing:'left'},{time:3.5,facing:'right',duration:1}]
};

test('source-time samples honour CCW joints, easing, part order and stepped image swaps', () => {
  const compiled=compileRiggedSpriteLayer(rig);
  assert.equal(sampleRiggedSpriteLayer(compiled,.99),null);
  assert.equal(sampleRiggedSpriteLayer(compiled,5),null);
  const first=sampleRiggedSpriteLayer(compiled,1.5);
  assert.deepEqual(first.parts.map(part => part.bone),['child','body']);
  assert.deepEqual(first.parts[0],{bone:'child',x:15.25,y:80,angle:78,pivot:[3,5],asset});
  const chorus=sampleRiggedSpriteLayer(compiled,3);
  assert.equal(chorus.facing,-1);
  assert.equal(chorus.parts[0].x,55.25);
  assert.deepEqual(chorus.parts[0].asset,alternate);
  assert.deepEqual(sampleRiggedSpriteLayer(compiled,1.5),first);
  assert.equal(sampleRiggedSpriteLayer(compiled,4).facing,.15);
  assert.equal(sampleRiggedSpriteLayer(compiled,4.5).facing,1);
  assert.equal(sampleRiggedSpriteLayer(compiled,2.5).parts[1].x,39.75);
});

test('canvas draws each sprite around its own pivot in author order without rounding', () => {
  const calls=[], context={};
  for (const name of ['save','translate','scale','rotate','drawImage','restore']) context[name]=(...args)=>calls.push([name,...args]);
  const pose=sampleRiggedSpriteLayer(compileRiggedSpriteLayer(rig),3);
  drawRiggedSpritePose(context,pose,ref=>ref.path);
  assert.deepEqual(calls.slice(0,3),[['save'],['translate',55.25,80],['scale',-1,1]]);
  assert.equal(calls[3][1],-78*Math.PI/180);
  assert.deepEqual(calls.filter(call=>call[0]==='drawImage'),[['drawImage','test-closed.png',-3,-5],['drawImage','test.png',-0,-0]]);
});

test('rejects cycles, unknown images, unpinned assets and ambiguous turns', () => {
  assert.throws(()=>compileRiggedSpriteLayer({...rig,bones:[{id:'body'},{id:'child',parent:'child'}]}),/cycle/);
  assert.throws(()=>compileRiggedSpriteLayer({...rig,parts:[{bone:'child',asset,variant_keys:[{time:3,variant:'absent'}]}]}),/variant/);
  assert.throws(()=>compileRiggedSpriteLayer({...rig,parts:[{bone:'child',asset:{path:'wrong.png'}}]}),/SHA-256/);
  assert.throws(()=>compileRiggedSpriteLayer({...rig,facing_keys:[{time:2,facing:'left',duration:1},{time:2.5,facing:'right'}]}),/overlap/);
});
