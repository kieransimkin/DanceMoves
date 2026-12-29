// Browser counterpart of FrameRudiments' source-time rigged-sprite layer.
const radians = Math.PI / 180;
const eases = ['linear', 'hold', 'smoothstep'];

function rows(value, min, max, label) {
  if (!Array.isArray(value) || value.length < min || value.length > max) {
    throw new RangeError(`${label} needs ${min}..${max} entries`);
  }
  return value;
}

function number(value, label, min = -1e6, max = 1e6) {
  if (!Number.isFinite(value) || value < min || value > max) throw new RangeError(`Invalid ${label}`);
  return value;
}

function pair(value, label) {
  return rows(value, 2, 2, label).map(point => number(point, label));
}

function name(value, label) {
  if (typeof value !== 'string' || !value.trim() || value.length > 160) throw new TypeError(`Invalid ${label}`);
  return value;
}

function after(keys, time) {
  let lo = 0, hi = keys.length;
  while (lo < hi) {
    const mid = (lo + hi) >>> 1;
    if (keys[mid].time <= time) lo = mid + 1;
    else hi = mid;
  }
  return lo;
}

function ordered(keys, label) {
  if (keys.some((key, i) => i && key.time <= keys[i-1].time)) throw new RangeError(`${label} must strictly increase`);
  return keys;
}

function channel(value) {
  if (typeof value === 'number') return number(value, 'rig channel');
  return ordered(rows(value?.keys, 1, 128, 'rig channel keys').map(key => {
    const ease = key.ease ?? 'linear';
    if (!eases.includes(ease)) throw new RangeError('Unknown rig key easing');
    return {time: number(key.time, 'rig key time', 0), value: number(key.value, 'rig key value'), ease};
  }), 'Rig key times');
}

function sample(keys, time) {
  if (typeof keys === 'number') return keys;
  const i = after(keys, time);
  if (i === 0 || i === keys.length) return keys[Math.max(0, i-1)].value;
  const a = keys[i-1], b = keys[i];
  let u = (time - a.time) / (b.time - a.time);
  if (a.ease === 'hold') u = 0;
  if (a.ease === 'smoothstep') u = u*u*(3-2*u);
  return a.value + (b.value-a.value)*u;
}

function orderedBones(input) {
  const bones = new Map();
  for (const row of rows(input, 1, 128, 'Rig bones')) {
    const id = name(row.id, 'bone ID');
    if (bones.has(id)) throw new TypeError('Duplicate rig bone ID');
    bones.set(id, {id, parent: row.parent ?? null, offset: pair(row.offset ?? [0,0], 'bone offset'),
      rotation: channel(row.rotation ?? 0)});
  }
  const rootCount = [...bones.values()].filter(bone => bone.parent === null).length;
  if (rootCount !== 1) throw new TypeError('Rig requires one root bone');
  const result = new Map(), visiting = new Set();
  function visit(id) {
    if (result.has(id)) return;
    const bone = bones.get(id);
    if (!bone || visiting.has(id)) throw new TypeError('Rig has an unknown parent or bone cycle');
    visiting.add(id);
    if (bone.parent !== null) visit(bone.parent);
    visiting.delete(id);
    result.set(id, bone);
  }
  for (const id of bones.keys()) visit(id);
  return [...result.values()];
}

function direction(value) {
  if (value !== 'left' && value !== 'right') throw new TypeError('Rig facing must be left or right');
  return value;
}

export function compileRiggedSpriteLayer(layer) {
  if (layer?.type !== 'rigged-sprite') throw new TypeError('Expected a FrameRudiments rigged-sprite layer');
  const id = name(layer.id, 'rig ID');
  const start = number(layer.start_seconds ?? 0, 'rig layer start', 0);
  const end = layer.end_seconds === undefined ? Infinity : number(layer.end_seconds, 'rig layer end', start);
  const sourceFacing = direction(layer.source_facing ?? 'right');
  const facing = direction(layer.facing ?? sourceFacing);
  const sign = value => direction(value) === sourceFacing ? 1 : -1;
  let previous = {time: -1, end: -1, sign: sign(facing)};
  const turns = rows(layer.facing_keys ?? [], 0, 128, 'Rig facing keys').map(key => {
    const time = number(key.time, 'facing time', 0);
    const duration = number(key.duration ?? 0, 'facing duration', 0);
    const target = sign(key.facing);
    if (time <= previous.time || time < previous.end - 1e-12 || duration && target === previous.sign) {
      throw new RangeError('Rig facing keys are out of order or overlap');
    }
    previous = {time, end: time+duration, sign: target};
    return previous;
  });
  const bones = orderedBones(layer.bones);
  const boneIds = new Set(bones.map(bone => bone.id));
  const parts = rows(layer.parts, 1, 256, 'Rig parts').map(part => {
    if (!boneIds.has(part.bone)) throw new TypeError('A rig part refers to an unknown bone');
    const variants = Object.entries(part.variants ?? {});
    if (variants.length > 16 || variants.some(([variant]) => variant === 'base')) throw new RangeError('Invalid rig variants');
    const assets = new Map([['base', part.asset], ...variants].map(([variant, ref]) => {
      if (!/^[a-f0-9]{64}$/i.test(ref?.sha256 ?? '') || typeof ref.path !== 'string' ||
          !ref.path.trim() || ref.path.length > 4096) throw new TypeError('Rig assets require a path and SHA-256');
      return [name(variant, 'variant'), {path: ref.path, sha256: ref.sha256.toLowerCase()}];
    }));
    const keys = ordered(rows(part.variant_keys ?? [], 0, 128, 'Rig variant keys').map(key => {
      if (!assets.has(key.variant)) throw new TypeError('Unknown rig variant');
      return {time: number(key.time, 'variant time', 0), variant: key.variant};
    }), 'Rig variant keys');
    return {bone: part.bone, pivot: pair(part.pivot ?? [0,0], 'part pivot'), assets, keys};
  });
  return {id, bones, parts, start, end, turns, initialSign: sign(facing),
    position: pair(layer.position ?? [0,0], 'rig position'), x: channel(layer.x ?? 0), y: channel(layer.y ?? 0)};
}

export function sampleRiggedSpriteLayer(layer, time) {
  if (!Number.isFinite(time) || time < layer.start || time >= layer.end) return null;
  const {bones, turns, initialSign, position, x, y} = layer;
  const root = [position[0]+sample(x,time), position[1]+sample(y,time), 0];
  const joints = new Map();
  for (const bone of bones) {
    const [px,py,angle] = bone.parent === null ? root : joints.get(bone.parent);
    const [dx,dy] = bone.offset;
    const cs = Math.cos(angle*radians), sn = Math.sin(angle*radians);
    joints.set(bone.id, [px+cs*dx+sn*dy, py-sn*dx+cs*dy, angle+sample(bone.rotation,time)]);
  }
  const turn = turns[after(turns,time)-1];
  let facing = turn?.sign ?? initialSign;
  if (turn && time < turn.end) {
    const phase = (time-turn.time)/(turn.end-turn.time);
    const width = .15+.85*Math.cos(Math.PI*phase)**2;
    facing *= phase >= .5 ? width : -width;
  }
  const pivot = joints.get(bones[0].id)[0];
  return {facing, parts: layer.parts.map(part => {
    const [x,y,angle] = joints.get(part.bone);
    return {bone:part.bone, x:pivot+(x-pivot)*facing, y, angle, pivot:part.pivot,
      asset:part.assets.get(part.keys[after(part.keys,time)-1]?.variant ?? 'base')};
  })};
}

export function drawRiggedSpritePose(context, pose, imageFor) {
  if (!pose) return;
  for (const part of pose.parts) {
    context.save();
    context.translate(part.x,part.y);
    context.scale(pose.facing,1);
    context.rotate(-part.angle*radians);
    context.drawImage(imageFor(part.asset),-part.pivot[0],-part.pivot[1]);
    context.restore();
  }
}
