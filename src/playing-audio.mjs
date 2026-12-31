// Tap native output without taking ownership of playback or routing it to speakers.
export function playingAudio(root) {
  const host = root.ownerDocument.defaultView;
  const mix = new Uint8Array(1024);
  const levels = {timeByteArray: mix, timeByteArrayL: mix, timeByteArrayR: mix};
  let current, context, node, analyser, stream, selected;
  function stop() {
    node?.disconnect();
    stream?.getTracks().forEach(track => track.stop());
    context?.close().catch(() => {});
    current = context = node = analyser = stream = undefined;
  }
  function select(event) {
    if (event.target.matches?.('audio,video')) selected = event.target;
  }
  function release(event) {
    if (event.target === current || event.type === 'pagehide') stop();
  }
  root.addEventListener('playing', select, true);
  root.addEventListener('pause', release, true);
  root.addEventListener('emptied', release, true);
  host.addEventListener('pagehide', release);
  function read() {
    const available = media => media && root.contains(media) && !media.paused && !media.ended;
    const media = available(selected) ? selected : Array.from(root.querySelectorAll('audio,video')).find(available);
    if (media !== current || media?.currentSrc !== currentURL) {
      stop();
      current = media;
      currentURL = media?.currentSrc;
      if (media) {
        try {
          const capture = media.captureStream || media.mozCaptureStream;
          const Audio = host.AudioContext || host.webkitAudioContext;
          if (!Audio || !capture) return null;
          stream = media.srcObject?.clone ? media.srcObject.clone() : capture.call(media);
          if (!stream.getAudioTracks().length) {
            stream.getTracks().forEach(track => track.stop());
            stream = undefined;
            return null;
          }
          context = new Audio();
          node = context.createMediaStreamSource(stream);
          analyser = context.createAnalyser();
          analyser.fftSize = mix.length;
          node.connect(analyser);
          context.resume().catch(() => {});
        } catch {
          stop();
          current = media;
        }
      }
    }
    if (!analyser || context.state !== 'running') return null;
    analyser.getByteTimeDomainData(mix);
    return mix.some(value => value !== 128) ? levels : null;
  }
  let currentURL;
  return {read, destroy() {
    root.removeEventListener('playing', select, true);
    root.removeEventListener('pause', release, true);
    root.removeEventListener('emptied', release, true);
    host.removeEventListener('pagehide', release);
    stop();
  }};
}
