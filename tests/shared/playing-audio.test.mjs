import test from 'node:test';
import assert from 'node:assert/strict';
import {playingAudio} from '../../src/playing-audio.mjs';
test('native samples follow the active player and release captured tracks', () => {
  let stopped = 0, listener;
  const media = value => ({paused:false, currentSrc:String(value), captureStream:()=>({
    value, getAudioTracks:()=>[{}], getTracks:()=>[{stop(){stopped++;}}]
  })});
  const players = [media(140),media(160)];
  class AudioContext {
    state = 'running';
    createMediaStreamSource(stream) { this.value = stream.value; return {connect(){},disconnect(){}}; }
    createAnalyser(){ return {getByteTimeDomainData: data => data.fill(this.value)}; }
    async resume(){}
    async close(){}
  }
  const tap = playingAudio({ownerDocument:{defaultView:{AudioContext,addEventListener(){},removeEventListener(){}}},contains:()=>true,
    querySelectorAll:()=>players, addEventListener:(type,fn)=>{if(type==='playing')listener=fn}, removeEventListener:()=>listener=null});
  assert.equal(tap.read().timeByteArray[0],140);
  players[1].matches = () => true;
  listener({target:players[1]});
  assert.equal(tap.read().timeByteArrayR[0],160);
  players.forEach(p=>p.paused=true);
  assert.equal(tap.read(),null);
  assert.equal(stopped,2);
  tap.destroy();
  assert.equal(listener,null);
});
