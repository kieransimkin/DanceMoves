import {compileRiggedSpriteLayer, drawRiggedSpritePose, sampleRiggedSpriteLayer} from './rigged-sprite.mjs';
import {createCanvasSurface} from './visualiser-resources.mjs';
import {createSpriteResources} from './visualiser-sprite-resources.mjs';
import {numberStyle} from './visualiser-helpers.mjs';

const neutral = new Set(['disabled','reduced-motion','forced-colors']);
const assetKey = asset => JSON.stringify([asset.path,asset.sha256]);

function imageDescriptor(asset, host, base, resolveAsset) {
  const override = resolveAsset?.(asset);
  const url = new URL(override ?? asset.path,base);
  // Chromium reports file:// for location.origin and null for its own Blob URLs.
  const localBlob = host.location.protocol === 'file:' && url.origin === 'null';
  const canUseBlob = override !== undefined && url.protocol === 'blob:' && (localBlob || url.origin === host.location.origin);
  if ((!canUseBlob && url.protocol !== 'https:' && url.protocol !== 'http:') || url.username || url.password) {
    throw new TypeError('Rig assets need a credential-free HTTP(S) URL or an explicitly resolved same-origin Blob');
  }
  url.hash = '';
  return {url:url.href,sha256:asset.sha256,columns:1,rows:1,custom:true};
}

function fit(context, surface, viewBox) {
  const [x,y,w,h] = viewBox;
  const scale = Math.min(surface.width/w,surface.height/h);
  context.translate((surface.width-w*scale)/2,(surface.height-h*scale)/2);
  context.scale(scale,scale);
  context.translate(-x,-y);
}

function compileLayers(value) {
  if (!Array.isArray(value) || !value.length || value.length > 16) {
    throw new RangeError('Rig needs 1..16 FrameRudiments layers');
  }
  return value.map(compileRiggedSpriteLayer);
}

export function createRiggedSpriteService(scope, runtime, resources) {
  const host = scope.root.ownerDocument.defaultView;
  const handles = new Map();
  const sprites = createSpriteResources(scope,{createBank({image,width,height}) {
    return {image,width,height,destroy() { image.close?.(); }};
  }});

  function animate(options = {}) {
    if (scope.disposed) throw new Error('DanceMoves mount is destroyed');
    const id = typeof options.id === 'string' ? options.id.trim() : '';
    if (!id || id.length > 160 || runtime.rudiments.get(id)) throw new TypeError('Rigged sprite requires a unique id');
    resources.assertIdAvailable(id);
    const target = resources.resolveElement(options.target,'Rig canvas');
    const audio = typeof options.audio === 'string' ? resources.resolveElement(options.audio,'Rig player') : options.audio;
    if (!audio) throw new TypeError('Rig needs a playback source');
    if (target.tagName.toLowerCase() !== 'canvas') throw new TypeError('Rig target must be a canvas');
    resources.assertCanvasAvailable(target);
    const context = target.getContext('2d');
    if (!context) throw new Error('Canvas 2D is unavailable');
    const viewBox = [...(options.viewBox ?? [])];
    if (viewBox.length !== 4 || viewBox.some(v => !Number.isFinite(v)) || viewBox[2] <= 0 || viewBox[3] <= 0) {
      throw new RangeError('Rig needs a finite [x,y,width,height] viewBox');
    }
    const layers = compileLayers(options.layers);
    const idleLayers = options.idle ? compileLayers(options.idle.layers) : [];
    const idleId = options.idle ? `rigged-sprite-idle:${id}` : null;
    if (idleId && runtime.rudiments.get(idleId)) throw new TypeError('The rig idle driver ID is already in use');
    const assets = new Map();
    for (const layer of [...layers,...idleLayers]) for (const part of layer.parts) for (const asset of part.assets.values()) {
      assets.set(assetKey(asset),asset);
    }
    if (assets.size > 64) throw new RangeError('Rig needs at most 64 unique assets');
    for (const prop of ['resolveAsset','mapTime']) if (options[prop] !== undefined && typeof options[prop] !== 'function') {
      throw new TypeError(`${prop} must be a function`);
    }
    const base = new URL(options.assetBaseUrl ?? host.document.baseURI,host.document.baseURI);
    const descriptors = new Map([...assets].map(([key,asset]) => [key,imageDescriptor(asset,host,base,options.resolveAsset)]));
    const sourceUrl = options.audioUrl ? new URL(options.audioUrl,host.document.baseURI).href : null;
    const playback = runtime.playbackSource(audio);
    if (options.idle?.mapTime !== undefined && typeof options.idle.mapTime !== 'function') throw new TypeError('idle.mapTime must be a function');
    let mapTime = options.mapTime;
    let mapIdleTime = options.idle?.mapTime;
    let enabled = options.enabled !== false;
    let driver, idleDriver, active = null, idleStart = 0, destroyed = false, error = null, images = null, last = null;
    const playbackEvents = ['play','playing','pause','ended'];
    const references = new Map();
    const canvas = createCanvasSurface(scope,target,context,{type:'rigged-sprite',
      label:options.label ?? 'Animated rigged character',
      pixelRatio:numberStyle(options,'pixelRatio',Math.min(2,host.devicePixelRatio || 1),.5,4),
      refresh() { (active === 'idle' ? idleDriver : driver)?.refresh(); }});

    function sync() {
      const next = idleId && (playback.paused || playback.ended) ? 'idle' : 'audio';
      if (active !== next) {
        active = next;
        if (active === 'idle') idleStart = host.performance.now();
      }
      if (active === 'idle') {
        driver?.setEnabled(false);
        idleDriver?.setEnabled(enabled);
      } else {
        idleDriver?.setEnabled(false);
        driver?.setEnabled(enabled);
      }
    }

    function releaseImages() {
      for (const ref of references.values()) ref.release();
      references.clear();
      images = null;
    }

    function cleanup() {
      if (destroyed) return;
      destroyed = true;
      driver?.destroy();
      idleDriver?.destroy();
      if (idleId) for (const event of playbackEvents) scope.unlisten(playback,event,sync);
      mapTime = null;mapIdleTime = null;
      releaseImages();
      canvas.destroy();
      handles.delete(id);
      resources.releaseCanvas(target);
    }

    const handle = {
      id, ready:null, destroy:cleanup, teardown:cleanup,
      snapshot() {
        const native = (active === 'idle' ? idleDriver : driver)?.snapshot();
        return {id,enabled,destroyed,sourceSeconds:last?.sourceSeconds ?? null,
          layerSeconds:last?.layerSeconds ?? null,idleSeconds:last?.idleSeconds ?? null,drawnParts:last?.drawnParts ?? 0,
          mode:active,
          status:destroyed ? 'destroyed' : error ? 'error' : native?.status ?? 'loading',
          error:error ?? native?.error ?? null};
      },
      setEnabled(value) {
        if (typeof value !== 'boolean') throw new TypeError('enabled must be boolean');
        if (!destroyed) { enabled = value;sync(); }
      }
    };
    resources.claimCanvas(target,handle);
    handles.set(id,handle);
    for (const [key,descriptor] of descriptors) references.set(key,sprites.acquire(descriptor));
    handle.ready = Promise.all([...references].map(async ([key,ref]) => [key,await ref.promise])).then(loaded => {
      if (destroyed) return handle;
      if (loaded.reduce((sum,[,asset]) => sum + asset.width*asset.height,0) > 33554432) {
        throw new RangeError('Rig images exceed the decoded pixel budget');
      }
      images = new Map(loaded);
      function render(frame,mode,selected,selectTime) {
        if (!images || destroyed || mode !== active) return;
        const source = frame.audio ?? playback;
        const sourceSeconds = source.currentTime;
        const currentSrc = source.element?.currentSrc || source.currentSrc || source.masterSourceUrl;
        const reason = neutral.has(frame.reason) || mode === 'audio' && !Number.isFinite(sourceSeconds)
          ? frame.reason : mode === 'audio' && sourceUrl && currentSrc !== sourceUrl ? 'source-mismatch' : null;
        canvas.clear();
        canvas.state(reason ?? frame.reason);
        last = {sourceSeconds,layerSeconds:null,drawnParts:0};
        if (reason) return;
        const seconds = mode === 'idle' ? Math.max(0,host.performance.now()-idleStart)/1000 : sourceSeconds;
        if (mode === 'idle') last.idleSeconds = seconds;
        const time = selectTime ? selectTime(seconds) : seconds;
        if (!Number.isFinite(time)) return;
        last.layerSeconds = time;
        context.save();
        fit(context,canvas,viewBox);
        for (const layer of selected) {
          const pose = sampleRiggedSpriteLayer(layer,time);
          if (!pose) continue;
          drawRiggedSpritePose(context,pose,asset => images.get(assetKey(asset)).image);
          last.drawnParts += pose.parts.length;
        }
        context.restore();
      }
      const common = {root:target,target,rudiment:'circle',amplitude:0,css:false,renderEveryFrame:true,
        enabled:false,offscreen:options.offscreen !== false};
      driver = runtime.rudiments.animate({...common,id,audio,clock:'audio',
        render:frame => render(frame,'audio',layers,mapTime)
      });
      if (idleId) {
        idleDriver = runtime.rudiments.animate({...common,id:idleId,clock:'page',
          render:frame => render(frame,'idle',idleLayers,mapIdleTime)});
        for (const event of playbackEvents) scope.listen(playback,event,sync);
      }
      sync();
      return Promise.all([driver.ready,idleDriver?.ready]).then(() => handle);
    }).catch(failure => {
      if (destroyed) return handle;
      error = String(failure.message || failure);
      driver?.destroy();
      idleDriver?.destroy();
      if (idleId) for (const event of playbackEvents) scope.unlisten(playback,event,sync);
      releaseImages();
      canvas.clear();
      canvas.state('error');
      throw failure;
    });
    handle.ready.catch(() => {});
    return Object.freeze(handle);
  }

  function destroyAll() { for (const handle of [...handles.values()]) handle.destroy(); }
  scope.onDispose(destroyAll);
  return Object.freeze({animate,destroyAll,get:id => handles.get(id) ?? null});
}
