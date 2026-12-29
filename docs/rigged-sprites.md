# Rigged sprites

`runtime.riggedSprites.animate` draws the same cutout layer format used by FrameRudiments. Each PNG keeps its original anchor and SHA-256. The Canvas follows the existing player through playback, pause, seek and replay. The application owns where the Canvas sits in the page.

Run `npm run build`, serve the repository over localhost and open [the synthetic rig example](../examples/rigged-sprites/index.html). Play or seek the silent test clock to see both arms and the main joint move. Set the browser to reduced motion to check the stopped state.

![The synthetic rig moving both arms during silent playback in Edge](media/rigged-sprite-dance.png)

```js
const dancer = runtime.riggedSprites.animate({
  id: 'cover-dancer',
  target: '#dancer',
  audio: '#track',
  audioUrl: 'https://example.com/media/matching-master.mp3',
  layers: project.layers.filter(layer => layer.type === 'rigged-sprite'),
  viewBox: [0, 0, 1024, 1024],
  assetBaseUrl: 'https://example.com/media/rig/',
  label: 'Animated cover character'
});
await dancer.ready;
```

- **Authoring.** Keep FrameRudiments layer positions, the parent tree, signed counter-clockwise rotations, source-time keyframes and back-to-front part order. Sprite variants switch at their exact keys. A facing key mirrors the whole cutout, including pinned props. Ordered overlapping layers draw in array order.
- **Clock.** Layer times default to the playback source’s current seconds. An optional `mapTime(sourceSeconds)` may map that same clock into a loop or an authored cue range. Return a nonfinite value for a time without a visible pose. Use `audioUrl` when the rig is tied to a particular source.
- **Idle.** Supply `idle: {layers, mapTime}` to draw another set of layers during pause and after the recording ends. Its time starts at zero on each transition to idle. The idle frame driver stops when playback takes over.
- **Assets.** Host static PNGs at the pinned paths. Browser requests verify all image hashes before drawing. HTTPS or localhost is required for Web Crypto. A local review can pass `resolveAsset` to return its own object URLs and release them after teardown.
- **Lifecycle.** The mounting scope owns the single Canvas and native frame driver. Hidden tabs and offscreen targets suspend updates by default. Reduced motion, forced colours and `setEnabled(false)` clear the decoration. Use `destroy()` when replacing an actor or page; removing the Canvas also tears down its owner.

The browser and offline compositor share the order, positions and angles. Their image samplers can produce different pixels along resampled edges.
