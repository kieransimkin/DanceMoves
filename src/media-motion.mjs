/** Playback-only clock for independent WordPress media. Never supplies lyric or cue events. */
import {loadYouTubeAPI} from './playback.mjs';

export function installMediaMotion(scope, api, host, registered) {
  const doc = host.document;
  const players = new Map();
  let active, frame = 0;
  const reduced = host.matchMedia('(prefers-reduced-motion: reduce), (forced-colors: active)');
  const clear = () => {
    if (frame) host.cancelAnimationFrame(frame);
    frame = 0;
    if (!active) return;
    const el = active.element;
    el.style.removeProperty('--dm-media-phase');
    el.style.removeProperty('--dm-media-seconds');
    el.removeAttribute('data-dm-playing');
    active = null;
  };
  function paint() {
    frame = 0;
    if (!active) return;
    const {element, read} = active;
    const time = read();
    if (!element.isConnected || !Number.isFinite(time)) return clear();
    if (doc.hidden || reduced.matches) return;
    const ticks = api.currentTick({clock:'audio'});
    const phase = ((ticks / 16) % 1 + 1) % 1;
    element.style.setProperty('--dm-media-phase', String(phase));
    element.style.setProperty('--dm-media-seconds', String(time));
    element.setAttribute('data-dm-playing','true');
    frame = host.requestAnimationFrame(paint);
  }
  function start(element, read) {
    clear();
    active = {element, read};
    paint();
  }
  function stop(element) { if (active?.element === element) clear(); }
  function native(event) {
    const el = event.target;
    if (!['AUDIO','VIDEO'].includes(el.tagName) || (el.autoplay && !el.controls)) return;
    if (event.type === 'playing') start(el, () => el.paused || el.ended ? NaN : el.currentTime);
    else stop(el);
  }
  for (const type of ['playing','pause','ended','emptied']) scope.listen(doc,type,native,true);
  function preference() {
    if (!active) return;
    if (frame) host.cancelAnimationFrame(frame);
    if (reduced.matches) {
      active.element.style.removeProperty('--dm-media-phase');
      active.element.style.removeProperty('--dm-media-seconds');
      active.element.removeAttribute('data-dm-playing');
    }
    paint();
  }
  scope.listen(doc,'visibilitychange',preference);
  scope.addMediaListener(reduced,preference);
  const motion = {
    time(master) {
      if (!active?.element.isConnected) return NaN;
      if (master?.activePlayer === active.element && !master.paused) return NaN;
      return active.read();
    },
    state(element,player,state) {
      if (scope.disposed) return;
      if (state === 1) start(element, () => player.getPlayerState?.() === 1 ? player.getCurrentTime() : NaN);
      else stop(element);
    }
  };
  function watch(el) {
    if (!el.isConnected || players.has(el) || registered.has(el)) return;
    let url;
    try {url = new URL(el.src);} catch {return;}
    if (!/^https:\/\/(www\.)?youtube(-nocookie)?\.com\/embed\/[\w-]{11}$/.test(url.origin+url.pathname)) return;
    const entry = {};
    players.set(el,entry);
    // Verified associations register first. Never replace an existing player.
    if (url.searchParams.get('enablejsapi') !== '1') {
      url.searchParams.set('enablejsapi','1');
      url.searchParams.set('origin',host.location.origin);
      el.src=url.href;
    }
    loadYouTubeAPI(host).then(YT=>{
      if (scope.disposed || !el.isConnected || registered.has(el) || players.get(el)!==entry) return;
      const update = event => {
        if (players.get(el) === entry && !registered.has(el)) motion.state(el,event.target,event.data);
      };
      const existing = el.id && YT.get?.(el.id);
      if (existing) {
        entry.player=existing;
        entry.listener=update;
        existing.addEventListener('onStateChange',update);
        update({target:existing,data:existing.getPlayerState?.()});
        return;
      }
      entry.player = new YT.Player(el,{events:{onStateChange:update,onReady(event) {
        update({target:event.target,data:event.target.getPlayerState()});
      }}});
      entry.listener=update;
    }).catch(()=>{players.delete(el);});
  }
  const visible = new host.IntersectionObserver(entries=>{
    for (const item of entries) if (item.isIntersecting) {
      visible.unobserve(item.target);
      // Let page-owned visibility observers claim mapped videos first.
      scope.window.setTimeout(()=>watch(item.target),80);
    }
  },{rootMargin:'200px'});
  function scan(node,added) {
    if (node.nodeType!==1) return;
    const frames = node.matches('iframe') ? [node] : node.querySelectorAll('iframe');
    for (const el of frames) {
      if (added) visible.observe(el);
      else {
        visible.unobserve(el);
        stop(el);
        const entry=players.get(el);
        players.delete(el);
        entry?.player?.removeEventListener?.('onStateChange',entry.listener);
      }
    }
  }
  const observer = new host.MutationObserver(records=>{
    for (const record of records) {
      record.removedNodes.forEach(node=>scan(node,false));
      record.addedNodes.forEach(node=>scan(node,true));
    }
  });
  observer.observe(doc.body,{childList:true,subtree:true});
  scan(doc.body,true);
  scope.onDispose(()=>{
    observer.disconnect();visible.disconnect();clear();
    for (const entry of players.values()) entry.player?.removeEventListener?.('onStateChange',entry.listener);
    players.clear();
  });
  return motion;
}
