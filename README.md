# DanceMoves

The opt-in [chromatic channel offset](docs/chromatic-offset.md) applies independent red, green and blue offsets to artwork or sprites. It can follow the shared phone-motion or pointer connection and preserves the original artwork alpha.

The opt-in [Butterchurn view](docs/butterchurn.md) accepts sprite or canvas input before the feedback warp and follows the existing playback callback at display cadence. The pinned engine loads on demand.

## Before every new workflow

Check the latest stable official release and the actual installed/imported version before starting; do not infer currency from a directory name or a development checkout. Read the current release notes, tagged capability documentation and relevant Potential problems. Use the [DanceFlow release preflight](https://github.com/kieransimkin/DanceFlow/blob/main/docs/workflows/release-preflight.md) and [complete capability references](https://github.com/kieransimkin/DanceFlow/blob/main/docs/capabilities/index.md).

People and agents should consider the full ecosystem, use all capabilities that materially serve the task, compose supported files/APIs, and improve a demonstrated reusable gap in its canonical tool. Record why no worthwhile change is justified when that is the result. Keep independent tool identities, compatibility, source clocks, privacy, model/download costs and publication/deployment permissions intact. Store weights and model-specific caches in the owning project's ignored `models/`.

## Find your route

[Shared JavaScript library and WordPress](#shared-javascript-library-and-wordpress) · [Page properties](#page-properties) · [Musical clock](#musical-clock) · [Optional variable-tempo / corrected Beat 1 maps from StemLab](#optional-variable-tempo--corrected-beat-1-maps-from-stemlab) · [Optional word-level lyrics and multi-song Pages](#optional-word-level-lyrics-and-multi-song-pages) · [Cue behavior and page API](#cue-behavior-and-page-api) · [Timed lyric pop-ups and visual-language workflow](#timed-lyric-pop-ups-and-visual-language-workflow) · [FrameRudiments visualisers for individual pages](#framerudiments-visualisers-for-individual-pages) · [Rudiment animation integration](#rudiment-animation-integration)

## Shared JavaScript library and WordPress

`@kieransimkin/dancemoves` exports browser ESM/CommonJS, optional React hooks,
and separate Node server services. All frontend engines, CSS, admin behaviour
and native DanceRudiments data have one canonical source in this repository.
The WordPress archive consumes the generated library; it contains no parallel
frontend implementation. PHP retains WordPress hooks, metadata and persistence.
The [WordPress directory checks](docs/wordpress-org.md#visualiser-integration-checks)
document the visualiser attachment and escaped-markup boundaries, local PHP
regressions and the contextual warnings retained in the official Plugin Check gate.

```sh
# Build this source checkout (Node 22.14+, npm, Python 3, PHP 8+ for tests).
npm install --ignore-scripts
npm run build
npm test
npm run test:legacy
# Generate the two separately installable browser/WordPress ZIPs.
python tools/package-web.py
python tools/package-wordpress.py
```

Commit the generated `package-lock.json` before a release tag. The release
workflow intentionally refuses unlocked dependencies; no unverified lockfile
is supplied by this patch. In consumer applications, after the first npm release:

```js
import { createDanceMoves } from '@kieransimkin/dancemoves';
import '@kieransimkin/dancemoves/styles.css';

const motion = createDanceMoves({
  root: document.querySelector('#my-epk'),
  bpm: 145,
  lyricTimingUrl: '/media/arcadians.lrc'
});
await motion.ready;
// motion.effects, motion.rudiments, motion.onCue, motion.onLyric, ...
// On route/component disposal:
motion.destroy();
```

For React and Next.js, use `@kieransimkin/dancemoves/react` inside a Client
Component. Importing the root or React package during SSR does not access the
DOM. Signed downloads and authenticated private motion capture are available
from `@kieransimkin/dancemoves/server` (Node only; never bundle server secrets).

| Guide | Contents |
| --- | --- |
| [JavaScript API](docs/javascript-api.md) | Existing timing/effects/native APIs, scoped mounts, lifecycle, metadata and phone input |
| [Rudiment visualisers](docs/rudiment-visualisers.md) | All 222 FrameRudiments views, 17 lazy sprite atlases, solid/music meshes, page-owned sources, styles, clocks and cleanup |
| [Rigged sprites](docs/rigged-sprites.md) | Draw FrameRudiments cutout rigs in a responsive Canvas that follows an existing player |
| [Spectrum visualisations](docs/spectrum-visualisations.md) | Compatible ten-mode spectrum API and calibration |
| [React and Next.js](docs/react-next.md) | Hooks, components, SSR, Strict Mode, Arcadians demos and App Router routes |
| [Node server API](docs/javascript-server.md) | Timing validation, signed MP3 delivery, authenticated private capture and storage adapters |
| [WordPress usage](docs/wordpress-shared-runtime.md) | All six Page metadata keys, separate build, compatibility handles and installation |
| [Architecture and migration](docs/shared-runtime-migration.md) | Single-source ownership and explicit browser/server/WordPress boundaries |
| [Feature coverage](docs/shared-feature-coverage.md) | Existing features mapped to APIs, demos and tests |
| [Builds and npm releases](docs/releasing-shared.md) | Tag-triggered npm/browser/WordPress artifacts and one-time trusted publishing setup |

```sh
npm run demo:prepare       # Hash-pinned Arcadians media from StemLab
npm run demo:react         # http://127.0.0.1:4173
npm run demo:next          # http://localhost:3000 (separate terminal)
```

The release workflow tests the same checkout, builds all three distributions,
and publishes npm plus the minified browser and WordPress archives for `v*`
tags. Prerelease versions use npm `next`. An npm trusted publisher (or an
explicit one-time bootstrap token) must be configured before automatic
publication. No secrets are included here.

## Page properties

Edit Page contains an **EPK Timing** meta box with:

- **BPM**: explicit finite value from 20 to 400. Blank means unknown and the public runtime uses 120 BPM without claiming that 120 is known.
- **Lyric Timing File**: a WordPress Media Library `.lrc` attachment.
- **Cue Timing File**: a WordPress Media Library `.lrc` or `.cue` attachment.
- **Timed lyric pop-ups**: off by default. Enable only when a canonical lyric LRC is selected and the EPK has an approved release-specific lyric treatment.
- **Ambient effect**: None or Paper planes (`_dance_moves_effect = "paper-planes"`). Only selected Pages load the plane assets; the existing hero must provide suitable containment.

The plugin stores attachment IDs and resolves their current WordPress URLs at render time. A hidden, revision-aware master-duration value in milliseconds supports safe matching of public audio that has the same programme length as the canonical master.

Timing files are limited to 1 MiB, must be strict UTF-8, must contain monotonic LRC/CUE timestamps, and cannot contain null or replacement characters. The browser parser treats file contents as data and never executes cue text.

## Musical clock

The shared CSS timing and tick-based helpers follow this numeric rule:

- one timing tick is one sixteenth of a beat: `3.75 / BPM` seconds;
- 16 ticks are one beat and 64 ticks are one 4/4 bar;
- DanceMoves-owned CSS animations, transitions and delays, and tick-based JavaScript effect lifetimes, use integer tick counts;
- durations greater than 16 ticks are rounded to the nearest multiple of 16 ticks;
- exact half-way cases round upward; and
- `prefers-reduced-motion` remains authoritative.

The paper-plane adapter combines page-clock ambient phase with continuous frame-delta physics; its manoeuvres are not audio-seekable or all integer-tick durations. See the [paper-plane clock contract](docs/api/paper-planes.md#rendering-and-lifecycle).

CSS receives versioned custom properties such as `--dance-moves-16t`. JavaScript uses `DanceMoves.durationMilliseconds(ticks)`. Orientation input keeps only the latest finite, screen-aligned sample; the shared scheduler publishes the latest meaningful target at a two-tick cadence and CSS transform transitions interpolate between targets. The first target remains immediate, jitter below the configured delta is suppressed, and teardown cancels any trailing target. Its two-second rolling normalisation is functional input processing, not a visual effect duration.

The catalogue adopter discovers the rendered EPK root, quantizes release-owned stylesheet, inline, computed and generated pseudo-element timing, registers the full release root for cue resets, and repeats the pass after dynamically inserted motion markup. It preserves the one-millisecond view-timeline sentinel used by November Christmas and the 0.01 ms reduced-motion sentinel. Under `prefers-reduced-motion: reduce`, the owned EPK subtree and its pseudo-elements are clamped to one 0.01 ms iteration.

The adopter changes timing ownership, not the creative design: selectors, keyframes, artwork, inputs and release identity remain page-specific. Pointer, scroll and orientation reactions remain event-driven. Canvas/WebGL effects that compute oscillator phase directly from frame time must use the public `DanceMoves.currentTick({ clock: "audio", audio })` value in their page adapter; CSS scanning cannot safely rewrite shader or drawing code.

An element can delay its CSS animation until a musical boundary:

```html
<div data-dance-moves-start-interval="16">Starts on a beat</div>
<div data-dance-moves-start-interval="64" data-dance-moves-start-clock="audio">Starts on a 4/4 bar of the active song</div>
```

Without `data-dance-moves-start-clock="audio"`, declarative starts use the page clock. For transitions or JavaScript-driven updates, use `DanceMoves.deferStart(element, ticks, { clock: "audio", start, id: "release:entrance" })` or `DanceMoves.scheduleAtInterval(ticks, callback, { id: "release:update" })`. Each returns a cancellation function. Stable IDs are required by the pre-live harness so synchronous page work can be attributed to its owning effect.

## Optional variable-tempo / corrected Beat 1 maps from StemLab

DanceMoves now accepts the **complete corrected beat map** exported by StemLab's
Beat correction editor (`stemlab.beat-timeline.v1`). Unlike the existing fixed-BPM
`beat-alignment.v1`, the map preserves every exact source sample frame, missing
or irregular beat, local BPM and the signed 64-pip Beat 1 offset. It is
**opt-in per page**: leave **Use corrected variable-tempo beat map** unchecked
and the existing fixed BPM, constant phase offset, cue clock, lyric timestamps,
and all other behaviour continue unchanged.

In WordPress **EPK Timing**, select **Analysed Master Audio**, paste the full
StemLab JSON into **StemLab full beat timeline JSON**, and explicitly enable the
checkbox. Its master SHA-256 is verified; the large export is normalised to
bounded authoritative beat anchors before storage/localisation. No additional
model, internet service or compulsory runtime is installed. Incorrect source
identity fails closed, and an invalid map cannot be saved over the previous
valid timing. The old **Beat alignment reading** field is retained separately.

The shared JS, React and Next.js API accepts `beatTimeline` with the same JSON
plus the verified `source_url`. `sourceTick()` and beat/bar scheduling interpolate
native fractional phase between edited anchors. `tempoAt()` exposes the local
BPM; `durationMillisecondsAt()` exposes beat-relative durations. Native
DanceRudiments callbacks, sprite playback, phase pulses and page CSS duration
variables follow changing BPM; page-only clocks remain fixed. Audio/recording,
lyric and cue timestamps remain in original master seconds. Registered excerpt
players are converted to master time *before* phase mapping.

See [variable-tempo integration, security, boundaries and examples](docs/variable-tempo.md).

## Optional word-level lyrics and multi-song Pages

DanceMoves accepts an independent **Per-word Lyric Timing File** next to the existing
per-line `.lrc` and cue attachment selectors in WordPress EPK Timing. Supported
formats are StemLab `words.tsv` (`start`, `end`, `probability`, `word`), JSON with
a `words` array, enhanced LRC (`<mm:ss.xx>word`) or one `[mm:ss.xx]word` per line.
All timestamps remain in the source audio clock; neither the corrected beat
map nor the lyric timing alters the media clock. The core exposes `onWord`,
`parseWordTimingFile` and `dance-moves-word` independently of `onLyric`.

WordPress Pages may opt into **Song collection** from their editor metabox. Add
1â€“24 tracks with separate master attachments, BPM, optional full variable-tempo
beat maps or fixed alignments, line lyrics, word timings and cue files. A
track selector and independent audio/time lanes are rendered automatically (or
via `[dance_moves_song_collection]` to control placement). Switching songs stops
the previous audio and destroys its scoped motion controller. Existing ordinary
Pages, page effects, fixed BPM/offsets and legacy uploads retain their contract.

Details, file limits, source checks, JavaScript hooks and repeatable editor steps:
[Word lyrics and multi-song pages](docs/word-and-multi-song.md).

## Cue behavior and page API

The runtime fetches the page's cue file, finds every `<audio>` whose duration matches the canonical programme, and follows each active player independently. Ordinary seeking re-indexes the cue cursor without replaying skipped cues. An exact cue landing within 50 milliseconds arms only that cue: paused players dispatch it once on the next playback start, while players already running dispatch it as soon as the seek completes.

When a cue occurs during playback, DanceMoves resets every currently running DanceMoves-owned CSS/Web Animation to its first frame and immediately continues it. It does not reset WordPress, browser, player-control or third-party animations.

Page adapters can subscribe without executing timing-file text:

```js
const unsubscribe = window.DanceMoves.onCue("CHORUS 1", detail => {
  // Perform a page-specific update.
}, { id: "release:chorus-state" });
```

`"*"` subscribes to all cues. The runtime also dispatches bubbling `dance-moves-cue` and backwards-compatible `kieran-epk-cue` custom events. Local harnesses can route a data-only cue through the same production path with `DanceMoves.fireCue({ name, type, time })`.

## Scrolling lyrics

Place `<div data-dance-moves-lyric-scroll></div>` inside the DanceMoves root to
show the full timed lyric track through a three-line frame. The current line
sits in the centre, with the previous and upcoming sung lines on either side.
The track glides one row as playback advances. Seeking jumps directly to the
correct line, and paused playback keeps that line readable.

Set `data-dance-moves-lyric-gap="countdown"` to show the beats remaining
and the upcoming lyric during the intro and gaps. Choose `previous`,
`message` or `none` for a different centre row while keeping the upcoming
lyric below it. In `previous` mode, the latest sung lyric stays in the
centre and the preceding sung lyric remains in the top row during a gap.

Use the normal `lyricTimingUrl` and shared stylesheet in JavaScript or React.
In WordPress, select the LRC attachment in EPK Timing and put the markup inside
the page's DanceMoves root. Mark the canonical audio with
`data-dance-moves-master` when the page has more than one player. This inline
mode is independent of the timed pop-up checkbox. Keep the complete readable
lyrics on the page for assistive technology.

[Styling and playback behaviour](docs/api/styling.md#scrolling-lyric-frame) ·
[Runnable example](examples/lyric-scroll/index.html)

## Timed lyric pop-ups and visual-language workflow

When enabled, DanceMoves creates one non-interactive, `aria-hidden` lyric layer and writes lyric text with `textContent`; timing-file text is never interpreted as markup. The full readable lyric section remains the accessible source, so rapid sung lines are not repeatedly announced by assistive technology. Blank LRC cues clear the layer. Reduced-motion mode keeps the words but removes entrance and exit motion; forced-colours mode supplies a high-contrast fallback.

Page adapters can respond to the same lyric state without running a second parser or clock:

```js
const removeLyrics = DanceMoves.onLyric(detail => {
  document.querySelector('.ks-epk')?.toggleAttribute(
    'data-hook-line',
    detail.normalisedText === 'HAVE SOME TAT'
  );
}, { id: 'release:lyric-treatment' });
```

Each detail also exposes `nextTime`, `nextText`, `nextNormalisedText` and `nextIndex` for the immediate next LRC entry. A blank next entry is deliberately preserved because its timestamp is a real lyric-clear boundary. The final entry reports `nextTime: null`, an empty next text and `nextIndex: -1`. Release adapters may use these fields with `detail.audio.currentTime` for seek-, pause- and playback-rate-safe choreography; they must not fetch or parse the LRC again.

The `nextVisibleTime`, `nextVisibleText`, `nextVisibleNormalisedText` and `nextVisibleIndex` fields instead describe the next nonblank lyric, skipping clear entries. Missing future entries use `null` time, empty text and index `-1`. The [lyric payload reference](docs/api/javascript.md#onlyric) specifies both sets of fields and the separate pause/end responsibilities of a custom renderer.

An EPK may override the neutral component through `.dance-moves-lyric-popover` and `.dance-moves-lyric-popover__text`, their public state attributes, and CSS custom properties. Adoption is a design task, not a switch-only task. Before enabling it for any release:

1. read the release's current visual-language record and inspect its artwork, typography, texture, palette, motifs and motion rules;
2. state what is observed, inferred, proposed and adopted;
3. design a unique lyric container, typography, entrance/replacement motion and any restrained cue-specific emphasis that belong to that song rather than copying another EPK;
4. use DanceMoves ticks or `onLyric()` only—never add a second LRC parser, timer or audio clock;
5. preserve real text, the complete readable lyrics, mobile safe areas, player/control clearance, `prefers-reduced-motion`, forced colours and a static fallback; and
6. stage and test ordinary lines, blank clears, repeated hooks, pause, resume, seek, end, narrow screens and long lines before action-time approval.

The release-local visual-language file and EPK change record must name the treatment, explain why it fits the song, record the fallback, and give a measurable acceptance test. If the visual evidence does not support a distinctive treatment yet, leave the checkbox off.

EPK code can attach one-shot or repeating handlers to the active master-length song clock:

```js
const removeNext = DanceMoves.onNextInterval(updateOnce, 16, { id: "release:next-beat" });
const removeLoop = DanceMoves.onEveryInterval(updateRepeatedly, 64, { id: "release:bar-loop" });

DanceMoves.onNextBeat(updateOnce);  // 16 ticks
DanceMoves.onEveryBeat(updateRepeatedly);
DanceMoves.onNextBar(updateOnce);   // 64 ticks, assuming 4/4
DanceMoves.onEveryBar(updateRepeatedly);
```

Every registration returns a remover. One-shot handlers remove themselves after firing. Repeating handlers pause with playback and stop at the end of the song or when their remover is called. “Bar” deliberately means four beats; a page using another meter should call the interval functions with its explicit tick count.

Performance diagnostics are disabled unless the boot configuration explicitly contains `diagnostics: true`. A development harness may then attach a bounded receiver with `DanceMoves.setDiagnosticsSink(callback)`. The core does not retain, log or transmit diagnostic records, and ordinary WordPress configuration does not enable the sink. Missing cue or interval IDs are reported as unattributed and block pre-live approval.

## FrameRudiments visualisers for individual pages

DanceMoves renders **all 222 FrameRudiments visualisers** through
`runtime.visualisers`: **84 views accepting native movement** and **138 calibrated spectral
views**. The catalogue includes particles, signed bars, paths, waveform and phase
histories; spectrum traces, waterfalls and spectrograms; 60 circular variants;
60 spectrum/spectrogram/waveform effects; **52 sprite/atlas modes**; and torus,
sphere and terrain in wire, **solid** and **music-aware** forms. The three music
views additionally support calibrated spectral deformation; music terrain can
use saved FFT history.
The existing ten-mode `runtime.spectrum` API and its styles remain compatible.

Movement views use one of the **15 existing native patterns** or selected axes of
an explicit saved `dancerudiments.recording`. Spectral views require the saved
StemLab Fourier calibration; log, mel, Bark, ERB and third-octave displays reposition
recorded bands. They do not compute new audio transforms. Every trail is rebuilt
from bounded native samples, so seeking is deterministic. Saved recordings retain
their capture BPM and origin even when the page has a different BPM or an optional
variable-tempo beat map.

**Song recordings belong to the page that uses them.** Imports and ordinary mounts
request no recording. A configured `visualiserRecordingUrl` is fetched only when
that page mounts a visualiser canvas. Old spectrum views and new visualisers in
one mount share the same URL request and one native sample table. The last owner
releases it; switching songs destroys the previous views and aborts pending loads.
The packages contain reusable geometry, 17 original pinned sprite atlases and generic rudiments, with no song
recordings, audio, model weights or example data. Prepack checks the complete
`lib/` inventory and rejects stray files added after the build.

**Sprite pixels also load on demand.** Set `visualiserAssetBaseUrl` to the hosted
`lib/assets/visualiser-sprites/` directory for npm/browser use; WordPress supplies
its plugin URL automatically. A sprite view fetches only its selected PNG,
verifies the pinned SHA-256, shares a bounded decoded-image/cell cache with other
views using that atlas, and releases it when its last owner leaves. Imports and
non-sprite views fetch no atlas. Custom artwork is an explicit page-owned
`style.sprite_asset: {url, sha256}` reference with a declared grid.

In WordPress, use the Page editor's **Dance-rudiment visualiser** box to choose a saved
recording **or** a native pattern, a renderer, and optional named axes. Insert
`[dance_moves_visualiser]` beside the player inside the same content root. Each
Multiple songs row has independent source/renderer/axis fields, sprite theme,
music terrain source and spectral-deformation controls, and creates its
canvas automatically when configured. The original **Dance-rudiment spectrum**
box and `[dance_moves_spectrum]` continue to work.

```js
// root contains this song's audio and a <canvas data-dance-moves-visualiser>.
const runtime = createDanceMoves({
  root,
  bpm: 120,
  visualiserRecordingUrl: '/uploads/this-song-fourier.json',
  visualiserRenderer: 'spectrogram-annular-heatmap'
});
await runtime.ready;
// Route or component cleanup:
runtime.destroy();
```

For a movement view that needs no recording:

```js
const view = runtime.visualisers.animate({
  id: 'native-path', target: canvas, audio,
  rudiment: 'helix', renderer: 'path', axes: ['x', 'y'],
  historyPips: 256, style: {line_width: 3, radius: 5}
});
await view.ready;
// view.pause(), resume(), setEnabled(), refresh(), reset(), destroy()
```

For an atlas view, configure its asset directory when creating the runtime:

```js
const sprites = createDanceMoves({
  root: spriteRoot,
  bpm: 120,
  visualiserAssetBaseUrl: '/assets/visualiser-sprites/'
});
const orbit = sprites.visualisers.animate({
  id: 'sprite-orbit', target: spriteCanvas,
  rudiment: 'helix', renderer: 'sprite-motion-orbit',
  style: {sprite_theme: 'generated-neon', sprite_size: 18, sprite_spin: 0.2}
});
await orbit.ready;
// sprites.destroy() in this root's route/component cleanup.
```

The six filled spatial modes use a bounded CPU depth buffer, mesh materials,
lighting and fog. `style.raster_size` defaults to 512 and caps the longest
internal edge; unusually expensive geometry reduces that resolution
deterministically. `snapshot().renderReport` identifies the CPU backend, actual
raster size, mesh work and source rows. `backend: 'auto'` reports the CPU fallback;
an explicit GPU request is rejected. Optional spectral music controls require at
least three calibrated bands, with no new audio-analysis models or DSP dependency.

Run `npm run build && npm run demo:visualisers` for the original synthetic gallery
at <http://127.0.0.1:4195>. It exposes all 222 identifiers, 17 sprite themes,
movement/spectral music controls and view selection/removal. Its example
recording and each selected atlas load only when needed.
See [all visualisers, family styles and source rules](docs/rudiment-visualisers.md),
the [gallery instructions](examples/visualisers/README.md), and the
[compatible basic spectrum API](docs/spectrum-visualisations.md).

This covers the complete renderer catalogue from FrameRudiments at
`c8d1c9a75630a88324e49a1446820392514092dd`, including its original atlas artwork and
40 static sprite controls. The Canvas adaptations preserve renderer identifiers
and sampled-input semantics. They do not promise pixel-identical Pillow output;
the optional native OpenGL backend, GPU shadows, universal offline postprocessing
and global style-modulation pipeline are outside this browser API.

**3.3.0** adds source-bound beat alignment, connecting saved StemLab BPM/first-beat readings
to the shared audio clock. WordPress's **EPK Timing** panel stores the reading
and verifies its selected master attachment by SHA-256. Procedural rudiments,
audio interval starts, pulses and sprite cycles use its fractional phase after
clip/preroll mapping; audio and lyric/cue timestamps keep their original clock.
Detector phase and fitted BPM remain labelled estimates. See
[beat-alignment setup, APIs and verification](docs/beat-alignment.md).

![Actual DanceMoves 3.3.0 example paused on the first beat: source time 0.125 seconds and rhythmic position zero](docs/screenshots/beat-alignment-first-beat.png)

The original synthetic click example starts its first beat at 0.125 seconds.
The blue source clock and amber rhythmic clock remain separately inspectable.
[Watch the actual browser demonstration](docs/videos/beat-alignment-browser.mp4)
(silent; native bounce, pulse and clock readings advance while lyric timestamps
retain source time). Capture context and hashes: [media receipt](docs/beat-alignment-media.json).

**3.2.0** adds native, non-looping playback of StemLab/DanceRudiments audio-derived movement recordings.  `runtime.recordings` composes the existing audio clock, shared player mapping, accessibility preferences and lifecycle. Captured BPM must match page metadata; samples retain their original integer-pip clock and never wrap. See [recording playback](docs/audio-recording-playback.md).

**3.1.23** secures WordPress motion-capture writes with authenticated
`manage_options` authorization. The private capture administration UI uses the
same capability. Published tokens no longer authorize uploads; cookie clients
send a fresh WordPress REST nonce and same-origin credentials, and administrators
have separate bounded upload quotas. Local recording/download stays available
without upload authorization. See the [capture contract](docs/api/wordpress.md#motion-capture-rest-api).
The real WordPress integration test reports its executed assertion count;
CI rejects a missing or zero-count summary as well as any failed check.

**3.1.22** fixes WordPress.org submission metadata: the Author URI points to
[Kieran's website](https://kieransimkin.co.uk/), separately from the plugin
homepage. The release checker rejects duplicate plugin/author URLs before
packaging. The plugin name remains **DanceMoves**.

**3.1.20** adds a shared playback transport for explicitly verified native and
YouTube players. Full-master players drive the existing musical effects; Shorts
map their offset and duration onto the master clock. See
[playback sources](docs/playback-sources.md) for provenance, controls and lifecycle.

**3.1.21** adds `publishPlayback()` and `receiveChildPlayback()` to connect an explicitly selected
child watch page to its parent runtime. The parent retains its existing cues,
lyrics and effect owners; closing or losing the child stops its clock. The
integration composes with the shared player API and requires its verified
master/excerpt mapping. See [child-page playback](docs/child-playback.md) and the
[standalone/modal example](examples/child-playback/README.md).

`connectPhoneMotion()` attaches suitable existing spatial effects to one shared
phone input route, preserving desktop pointer input. See the
[connection guide](docs/phone-motion-connections.md) for permission UI, consumer
fan-out, motion switches and lifecycle verification.

[![DanceMoves logo](https://raw.githubusercontent.com/kieransimkin/DanceMoves/v3.1.14/docs/branding/logo.png)](https://kieransimkin.co.uk/danceflow/)

By **[Kieran Simkin](https://kieransimkin.co.uk/)** · [DanceFlow ecosystem](https://kieransimkin.co.uk/danceflow/) · [Vector logo and usage guide](docs/branding/README.md).

BPM-synchronised web motion, effects and media clocks for JavaScript, React, Next.js and WordPress. https://kieransimkin.co.uk/


**DanceFlow musical motion by Kieran Simkin.** One JavaScript runtime for plain
websites, React, Next.js and the separately packaged WordPress adapter.

**3.1.10** adds the explicit A Whole New Christmas orientation mapping and
shared-control timing so its release-scoped pointer, phone-tilt and hover
choreography can compose with the existing playback and DanceRudiments APIs.

**3.1.8** remembers the visitor's phone-motion choice across same-origin pages.
Tilt-enabled pages resume listening without another permission request when the
browser still permits sensor readings. If permission has expired, the enable
button remains available. Browser permission is not stored or made permanent;
see [phone-motion behaviour and verification](docs/phone-motion-preference.md).

**3.1.13** makes accessibility preferences authoritative at quality-controller
startup as well as after change events, so a page loaded with reduced motion or
forced colours already active begins in its minimal tier and restores its prior
tier when the preference is removed.

**3.1.12** adds `DanceMovesEffects.spritePlayback()`, a reusable media-clock
sprite-atlas controller. Frame choice follows `audio.currentTime` across play,
pause, seek, rate change, visibility and restoration; reduced motion, forced
colours, ended media and teardown use a declared static pose, while adaptive
tiers reduce update frequency without accumulating phase drift. See the
[shared-effects reference](docs/api/effects.md#spriteplaybackoptions).

## Rudiment animation integration

DanceMoves now exposes `DanceMoves.rudiments` (also `DanceMovesRudiments`) for the
pinned DanceRudiments 0.2.0 API. The build verifies its 1,731-movement upstream
catalogue, then compiles every integer sample for only the 15 movements selected
in `vendor/dancerudiments/UPSTREAM.json`. The compact browser WebAssembly contains
no JavaScript motion-formula mirror or runtime CDN dependency.

The integration converts 16 DanceMoves ticks per beat to 64 DanceRudiments pips
per beat. Controllers share one animation-frame scheduler and provide explicit
page/audio clocks, pause/seek handling, cue resets, accessibility and visibility
suspension, CSS-variable or callback rendering, snapshots and teardown.

The existing Clay/Stars page uses API 1.1.0's `clay_background` for its
atmosphere translation. Half-speed sampling preserves the original eight-beat
cycle; the existing rotation, scale and opacity treatment shares the new phase.
The original CSS remains the capability-failure fallback. No page-content edit
is required, and the legacy-plugin coexistence guard remains authoritative.

See [the complete rudiment API reference](RUDIMENTS-API.md),
[TypeScript declarations](RUDIMENTS-API.d.ts) and the
[pinned source record](vendor/dancerudiments/UPSTREAM.json).
Run `node tools/verify-rudiments.cjs` and the new tests before packaging. This
Native and lifecycle contracts do not substitute for signed-out WordPress,
real-browser and physical-device acceptance.

## Reusable effect primitives (2.8.0)

DanceMoves 2.8.0 keeps repeated motion and playback mechanisms out of individual EPK payloads. The shared code owns input acquisition, requestAnimationFrame scheduling, cached geometry, audio phase, cue subscription, cue deduplication, crossing detection, seeking, pause/resume, current-time restoration, visibility and motion-preference lifecycle, and recoverable quality measurement. EPK pages keep only declarative cue data, scoped CSS and optional appearance/render callbacks.

`DanceMovesEffects.cueTimeline()` is the reusable playback state machine. Supply an audio element, sorted or unsorted cue objects and page-specific `onCue`/`render` callbacks. The primitive rebuilds state from `audio.currentTime` after seeks and visibility or preference changes, does not replay skipped cues, prevents duplicate cue firing within one traversal, and resumes from the actual playback position without maintaining a page-local clock.

| Motion type | Shared API | Replaces repeated page code | Page-owned surface |
| --- | --- | --- | --- |
| Bounded pointer/parallax | `DanceMovesEffects.pointer()` | pointer normalisation, cached bounds, one-write-per-frame scheduling, leave/orientation/visibility reset | CSS consuming `--dance-moves-x` / `--dance-moves-y`, or a `render({x,y})` callback |
| Audio-phase pulse | `DanceMovesEffects.playbackPulse()` | play/pause/rate/seek listeners, BPM-derived duration and phase correction | a playing class plus CSS using the configured duration/delay properties, or a render callback |
| Cue-local finite state | `DanceMovesEffects.cueClass()` | named DanceMoves cue subscription, bounded lifetime, retrigger and accessibility teardown | a class-styled subject or one finite render callback; never a full-frame repetitive colour layer |
| [Layout reveal](docs/api/effects.md#layoutrevealoptions) | `DanceMovesEffects.layoutReveal()` | event ownership, measured opening animation, preference and resize cancellation | a root element, open and close event names, and CSS for the two sizes |
| Cue timeline and state restoration | `DanceMovesEffects.cueTimeline()` | crossing deduplication, seek/visibility/preference reconstruction, effect pause/resume | declarative cue objects and `onCue`/`render` callbacks; persistent state derives from active intervals |
| Media-clock sprite atlas | `DanceMovesEffects.spritePlayback()` | frame mapping, play/pause/seek/rate listeners, visibility and preference restoration, quality throttling and teardown | an approved atlas, bounded stage, verified cycle/phase configuration and CSS consuming frame/row/column properties |
| Recoverable quality tier | `DanceMovesEffects.quality()` | visibility-safe sampling, sustained downgrade, continued recovery checks and hysteresis | CSS keyed from `data-dance-moves-quality`, plus an optional tier-change callback |

The runtime is page and release agnostic. It contains no release names, slugs, page IDs, song tempos, cue names, colours, images or drawing styles. It dispatches `dance-moves-effects-ready` after the API is installed so page-owned inline code can mount adapters even when WordPress prints the plugin in the footer.

```js
function mountEffects() {
  var effects = window.DanceMovesEffects;
  effects.pointer({ id: "release:hero-depth", root: ".ks-epk", bounds: ".epk-hero" });
  effects.playbackPulse({ id: "release:player-pulse", root: ".ks-epk", audio: "audio", ticks: 32, className: "is-playing" });
  effects.cueClass({ id: "release:chorus-glow", root: ".ks-epk", cue: "CHORUS 1", className: "is-chorus", durationTicks: 64 });
}
if (window.DanceMovesEffects) mountEffects();
else document.addEventListener("dance-moves-effects-ready", mountEffects, { once: true });
```

Each mount returns `snapshot()` and `teardown()` methods and is deduplicated by stable ID. `DanceMovesEffects.snapshot()` exposes current instances for a harness without retaining or transmitting frame samples. Pages should prefer CSS-only consumers; use callbacks only when the look genuinely needs custom drawing or DOM state.

## WordPress examples: Arcadians and complete feature coverage

These examples target the **2.9.0 source** on `main` at
`c4252556774f38cad6d75b1a52de7917d2c65af0`, including the applied rudiments
integration. The last published release checked for this change was 2.8.0.
No production PHP/JavaScript is changed by this examples patch.

The [live Arcadians EPK](https://kieransimkin.co.uk/arcadians/) supplies the
145 BPM, ten-chapter journey and visual premise. The checked-in Arcadians
migration source uses `pointer`, a 64-tick `playbackPulse`, and recoverable
`quality`. The **Real-page-inspired** demo adapts that pattern; it is not an
export or a claim to have verified the live page’s raw JavaScript. Every other
page is marked **Supplementary** and uses the same song to demonstrate features
not established by that live-page inspection.

### Run the simulated WordPress gallery

From a complete checkout (not the WordPress ZIP), run:

```sh
python tools/prepare-wordpress-examples.py
python tools/serve-wordpress-examples.py
```

Open `http://127.0.0.1:8765/examples/wordpress/`. For an existing StemLab checkout,
use `python tools/prepare-wordpress-examples.py --stemlab-root ../stemlab` instead
of downloading. Both paths verify the exact MP3 and cover SHA-256 hashes. The
96-tag canonical LRC retains its BOM and cue content with repository-standard LF; the
section JSON and CUE are derived from the artist-authored reference sections.
No replacement tone, song or fabricated model analysis is used if assets are missing.

The simulated theme, local metadata editor, revision history and HTTP endpoints
are **development fixtures**, not WordPress itself. The actual checked-out
DanceMoves scripts and native WASM power the examples. Each example shows its
stored metadata, emitted boot configuration, source, transport and bounded log.
State changes are in memory only; no request can publish or alter the live site.
The server binds only to loopback and never ships in the plugin ZIP.

### Set up a real WordPress Page

Activate DanceMoves, create a draft Page, add the supplied [HTML block](examples/wordpress/wordpress/arcadians-markup.html),
and replace its audio/artwork URLs with your own Media Library URLs. Copy the
[child-theme enqueue recipe](examples/wordpress/wordpress/enqueue-example.php),
[JavaScript](examples/wordpress/wordpress/arcadians-example.js) and
[CSS](examples/wordpress/wordpress/arcadians-example.css) as explained in the
[detailed WordPress guide](docs/wordpress-examples.md). **Do not paste PHP into
a Page or rely on inline JavaScript surviving WordPress filtering.**

The examples below use `root` for the Page’s `.ks-epk`, `audio` for its real
`<audio>`, `art`/`subject` for an owned decorative element, and `show`/`inspect`/
`entrance`/`drawNativeOffset` for your own callbacks. These snippets describe API
calls; complete executable implementations and controls are linked per demo.
Top-level `await` snippets belong in an async function or a JavaScript module.

### Every stored metadata key

| Key | Editor / default | Arcadians example | Important boundary |
| --- | --- | --- | --- |
| `_dance_moves_bpm` | BPM; blank/invalid resolves to 120 fallback | `145` | Finite 20–400, up to three decimal places; not detected automatically. |
| `_dance_moves_lyric_timing_id` | Lyric Timing File; unset/0 | Real Media Library ID of canonical LRC | Store an attachment ID, not a URL; simulated ID 9001 must never be copied to a site. |
| `_dance_moves_cue_timing_id` | Cue Timing File; unset/0 | Real ID of `sections.cue` or another valid LRC-style cue file | Simulated ID 9002 is not a WordPress ID. `.cue` uses bracket timestamps, not CD cuesheet syntax. |
| `_dance_moves_lyric_popups_enabled` | Timed lyric pop-ups; false | `true` only for the lyric demo | Opt in after styling review; does not disable `onLyric()` parsing/subscriptions when false. |
| `_dance_moves_master_duration_ms` | Hidden advanced field; 0/discovery | `273604.558` | Milliseconds of canonical master, not BPM or sample count. Not REST-visible. |
| `_dance_moves_effect` | Ambient effect; empty string | `"paper-planes"` only in the plane demo | Empty means none. `"none"` is not a stored option. Generic visualiser controls are in the separate Dance-rudiment visualiser box; no orientation selector exists. |

The simulated editor displays all six keys for **each** demo. It validates the
five editable keys, preserves previous values on invalid saves, keeps ten local
revisions, and reloads scripts after a save. Its attachment map is deliberately
small; it is not a Media Library or authentication implementation.

For real advanced setup, copy [page-settings.example.json](examples/wordpress/wordpress/page-settings.example.json),
replace the Page/attachment IDs, and run the validating helper on staging:

```sh
wp eval-file examples/wordpress/wordpress/configure-page.php page-settings.json --user=YOUR_ADMIN_LOGIN
```

This updates only supplied keys, validates timing attachments before writing,
prints read-back configuration, and never changes Page content or publication.
Direct WP-CLI/REST ID writes do **not** run the editor’s full timing-file validation;
use the helper or save through the EPK Timing box. See the guide for editor,
WP-CLI, REST, revision and clearing examples.

### Coverage map

| Demo | Source | Metadata / special setup |
| --- | --- | --- |
| [Arcadians: ancient to future](examples/wordpress/arcadians.html) | [Real-page-inspired / runnable module](examples/wordpress/demos/arcadians.mjs) | 145 BPM; lyric attachment, cue attachment |
| [Page metadata and revisions](examples/wordpress/metadata.html) | [Supplementary / runnable module](examples/wordpress/demos/metadata.mjs) | 145 BPM; lyric attachment, cue attachment |
| [Musical clock and CSS timing](examples/wordpress/clock.html) | [Supplementary / runnable module](examples/wordpress/demos/clock.mjs) | 145 BPM; no extra metadata |
| [Starts, beats and interval handlers](examples/wordpress/scheduling.html) | [Supplementary / runnable module](examples/wordpress/demos/scheduling.mjs) | 145 BPM; no extra metadata |
| [Named cues, events and animation ownership](examples/wordpress/cues.html) | [Supplementary / runnable module](examples/wordpress/demos/cues.mjs) | 145 BPM; cue attachment |
| [Canonical lyrics and look-ahead](examples/wordpress/lyrics.html) | [Supplementary / runnable module](examples/wordpress/demos/lyrics.mjs) | 145 BPM; lyric attachment, lyric opt-in |
| [Master-length audio discovery](examples/wordpress/audio.html) | [Supplementary / runnable module](examples/wordpress/demos/audio.mjs) | 145 BPM; no extra metadata |
| [Bounded pointer and parallax](examples/wordpress/pointer.html) | [Supplementary / runnable module](examples/wordpress/demos/pointer.mjs) | 145 BPM; no extra metadata |
| [Audio-phase pulse](examples/wordpress/pulse.html) | [Supplementary / runnable module](examples/wordpress/demos/pulse.mjs) | 145 BPM; no extra metadata |
| [Finite cue-triggered class](examples/wordpress/cue-class.html) | [Supplementary / runnable module](examples/wordpress/demos/cue-class.mjs) | 145 BPM; cue attachment |
| [Restorable cue timeline](examples/wordpress/timeline.html) | [Supplementary / runnable module](examples/wordpress/demos/timeline.mjs) | 145 BPM; no extra metadata |
| [Recoverable quality tiers](examples/wordpress/quality.html) | [Supplementary / runnable module](examples/wordpress/demos/quality.mjs) | 145 BPM; no extra metadata |
| [CSS catalogue adoption](examples/wordpress/catalogue.html) | [Supplementary / runnable module](examples/wordpress/demos/catalogue.mjs) | 145 BPM; no extra metadata |
| [All nine orientation mappings](examples/wordpress/orientation.html) | [Supplementary / runnable module](examples/wordpress/demos/orientation.mjs) | 145 BPM; choose all nine mapped fixtures |
| [Orientation helpers and schedulers](examples/wordpress/orientation-math.html) | [Supplementary / runnable module](examples/wordpress/demos/orientation-math.mjs) | 145 BPM; no extra metadata |
| [Clay adapter with Arcadians audio](examples/wordpress/clay.html) | [Supplementary / runnable module](examples/wordpress/demos/clay.mjs) | 145 BPM; cue attachment, Clay-shaped mapped fixture |
| [Paper-plane ambient effect](examples/wordpress/planes.html) | [Supplementary / runnable module](examples/wordpress/demos/planes.mjs) | 145 BPM; effect=paper-planes |
| [All 15 native rudiments](examples/wordpress/rudiments.html) | [Supplementary / runnable module](examples/wordpress/demos/rudiments.mjs) | 145 BPM; cue attachment |
| [Rudiment custom renderer and clocks](examples/wordpress/rudiment-canvas.html) | [Supplementary / runnable module](examples/wordpress/demos/rudiment-canvas.mjs) | 145 BPM; cue attachment |
| [Bounded diagnostics and events](examples/wordpress/diagnostics.html) | [Supplementary / runnable module](examples/wordpress/demos/diagnostics.mjs) | 145 BPM; lyric attachment, cue attachment, diagnostics boot flag, not metadata |
| [Accessibility and lifecycle](examples/wordpress/accessibility.html) | [Supplementary / runnable module](examples/wordpress/demos/accessibility.mjs) | 145 BPM; no extra metadata |
| [MP3 download versus playback](examples/wordpress/downloads.html) | [Supplementary / runnable module](examples/wordpress/demos/downloads.mjs) | 145 BPM; local HTTP simulation |
| [Motion capture REST contract](examples/wordpress/capture.html) | [Supplementary / runnable module](examples/wordpress/demos/capture.mjs) | 145 BPM; local HTTP simulation |

### Feature-by-feature WordPress recipes

#### 1. Arcadians: ancient to future

Pointer, four-beat playback pulse, quality tiers and a ten-section journey. Follow the live Arcadians page’s structure; this is a teaching adaptation, not a saved production page.

```js
const pointer = DanceMovesEffects.pointer({id:'arc:depth', root, bounds:art, target:art});
const pulse = DanceMovesEffects.playbackPulse({id:'arc:pulse', root, audio,
  ticks:64, className:'is-playing', propertyPrefix:'--arc-pulse'});
const quality = DanceMovesEffects.quality({id:'arc:quality', root,
  tiers:['full','reduced','minimal'], sampleMilliseconds:1500});
// Page-owned CSS consumes --dance-moves-x/y, --arc-pulse-duration/delay and quality attributes.
```

[Run the example](examples/wordpress/arcadians.html) · [Read its complete source](examples/wordpress/demos/arcadians.mjs).

#### 2. Page metadata and revisions

Set BPM, timing attachments, lyric opt-in and ambient effect. The sidebar is a local simulator. IDs 9001/9002 are fixtures, never real WordPress attachment IDs.

```js
// Server-side metadata supplies the runtime configuration; do not replace it in page JS.
console.log(DanceMoves.bpm, DanceMoves.bpmSource);
// Audio URLs belong in <audio>/<source>; attachments below are real Media Library IDs.
// _dance_moves_effect = "paper-planes" selects planes; "" selects no ambient adapter.
```

[Run the example](examples/wordpress/metadata.html) · [Read its complete source](examples/wordpress/demos/metadata.mjs).

#### 3. Musical clock and CSS timing

Inspect ticks, pips, beats, bars, duration quantisation and clock selection. Watch the page clock before playback, then compare the explicit audio clock.

```js
const tickMs = DanceMoves.durationMilliseconds(1);
const beatMs = DanceMoves.durationMilliseconds(16);
const barMs = DanceMoves.durationMilliseconds(64); // Four beats, not a meter detector.
const quantised = DanceMoves.quantizeTicks(24); // 32 (long durations round to whole beats).
const boundary = DanceMoves.nextIntervalTick(16, 17, true);
const pageTicks = DanceMoves.currentTick({clock:'page'});
const audioTicks = audio.currentTime * DanceMoves.bpm * 16 / 60; // Frozen while paused.
```

[Run the example](examples/wordpress/clock.html) · [Read its complete source](examples/wordpress/demos/clock.mjs).

#### 4. Starts, beats and interval handlers

One-shot and repeating scheduling; deferred CSS starts; cancellation. Start audio, register a beat/bar callback, cancel it, then try a deferred entrance.

```js
const cancelStart = DanceMoves.scheduleAtInterval(16, show, {clock:'page', id:'arc:start'});
const cancelEntrance = DanceMoves.deferStart(art, 64, {clock:'audio', audio, id:'arc:entrance'});
const nextBeat = DanceMoves.onNextBeat(show, {id:'arc:next-beat'});
const everyBeat = DanceMoves.onEveryBeat(show, {id:'arc:beat'});
const nextBar = DanceMoves.onNextBar(show, {id:'arc:next-bar'});
const everyBar = DanceMoves.onEveryBar(show, {id:'arc:bar'});
const nextThree = DanceMoves.onNextInterval(show, 48, {id:'arc:next-three'});
const everyThree = DanceMoves.onEveryInterval(show, 48, {id:'arc:three'});
// Call each returned remover during teardown. Define show(detail) for your appearance.
```

[Run the example](examples/wordpress/scheduling.html) · [Read its complete source](examples/wordpress/demos/scheduling.mjs).

#### 5. Named cues, events and animation ownership

File parsers, normalised names, manual cues, exact seek landings and owned animation resets. Seek to Drop 1 while paused, then play. Compare owned animation with the theme’s unowned spinner.

```js
const remove = DanceMoves.onCue('DROP 1', detail => show(detail), {id:'arc:drop'});
const removeAll = DanceMoves.onCue('*', detail => inspect(detail), {id:'arc:all'});
const removeScope = DanceMoves.registerAnimationScope(root, ['.my-local-effect']);
DanceMoves.fireCue({name:'DROP 1', type:'SECTION', time:104.01}); // Explicit/manual path.
DanceMoves.resetRunningAnimations(audio);
DanceMoves.parseTimingFile('[01:44.01][SECTION: DROP 1]');
DanceMoves.normaliseCueName('Drop-1!');
// Also: document events dance-moves-cue / kieran-epk-cue; KieranEpkMotion is the core alias.
```

[Run the example](examples/wordpress/cues.html) · [Read its complete source](examples/wordpress/demos/cues.mjs).

#### 6. Canonical lyrics and look-ahead

Built-in popover, custom onLyric listener, immediate-next and next-visible lyric values. Seek to 2.89, 7.76 and 7.81 seconds to inspect sung, blank-clear and next-line states.

```js
const remove = DanceMoves.onLyric(detail => {
  currentLine.textContent = detail.text; // Blank is a real clear boundary.
  nextLine.textContent = detail.nextVisibleText;
  inspect({nextTime:detail.nextTime, nextVisibleTime:detail.nextVisibleTime});
}, {id:'arc:lyrics'});
// Hide YOUR custom layer on pause/end; core does not publish an empty event then.
DanceMoves.parseLyricTimingFile('[00:02.89]No crown, no concrete\n[00:07.76]');
// Built-in popover needs canonical LRC + _dance_moves_lyric_popups_enabled=true.
```

[Run the example](examples/wordpress/lyrics.html) · [Read its complete source](examples/wordpress/demos/lyrics.mjs).

#### 7. Master-length audio discovery

Bind two copies of the master; derive a short Arcadians excerpt and show why it is excluded. The eight-second excerpt is cut from the same MP3 in your browser, not a different demonstration song.

```js
root.append(newAudioElement); // Real <audio> with the same programme length.
newAudioElement.addEventListener('loadedmetadata', () => DanceMoves.discoverAudio());
// data-dance-moves-timing="master-length" identifies an eligible bound player.
// Tolerance is max(0.25 seconds, duration/100000); short excerpts must not match.
// Master duration is 273604.558 milliseconds for the reference Arcadians master.
```

[Run the example](examples/wordpress/audio.html) · [Read its complete source](examples/wordpress/demos/audio.mjs).

#### 8. Bounded pointer and parallax

Cached bounds, clamped input, custom render, reset and teardown. Move over the stage or use the manual controls. Manual set is not physical sensor evidence.

```js
const pointer = DanceMovesEffects.pointer({id:'arc:pointer', root, target:art, bounds:art,
  render:({x,y}) => inspect({x,y})});
pointer.reset('manual');
inspect(pointer.snapshot());
// pointer.set(x,y) is an immediate manual override; enforce accessibility yourself.
pointer.teardown(); // Discard the handle when its owning surface is removed.
```

[Run the example](examples/wordpress/pointer.html) · [Read its complete source](examples/wordpress/demos/pointer.mjs).

#### 9. Audio-phase pulse

Duration/delay CSS variables, playback-rate changes, seeking and pause. Play, change rate, seek to a chapter, pause and inspect the CSS phase.

```js
const pulse = DanceMovesEffects.playbackPulse({id:'arc:pulse', root, audio,
  ticks:64, className:'is-playing', propertyPrefix:'--arc-pulse'});
// CSS: animation: myPulse var(--arc-pulse-duration) ease var(--arc-pulse-delay) infinite;
pulse.sync(); inspect(pulse.snapshot());
pulse.teardown(); // No autonomous audio timer is needed.
```

[Run the example](examples/wordpress/pulse.html) · [Read its complete source](examples/wordpress/demos/pulse.mjs).

#### 10. Finite cue-triggered class

Cue subscription, retriggering, bounded wall-clock lifetime, fire and clear. Fire DROP 1. This finite class is not an audio-restored interval; its timer does not freeze on pause.

```js
const accent = DanceMovesEffects.cueClass({id:'arc:accent', root, cue:'DROP 1',
  className:'my-drop-accent', durationTicks:64});
accent.fire({name:'DROP 1'}); // Manual demonstration; normally the core cue bus fires it.
accent.clear('manual'); inspect(accent.snapshot());
accent.teardown(); // Lifetime is wall-clock based, not paused/restored with audio.
```

[Run the example](examples/wordpress/cue-class.html) · [Read its complete source](examples/wordpress/demos/cue-class.mjs).

#### 11. Restorable cue timeline

Crossing detection, no replay of skipped cues, active interval reconstruction and restore. Seek into a Drop, backwards into a Verse, pause, resume, and use manual restore.

```js
const timeline = DanceMovesEffects.cueTimeline({id:'arc:sections', root, audio,
  cues:[{id:'drop-1',time:104.01,end:133.94,data:{era:'future'}}],
  onCue:event => entrance(event.cue),
  render:state => root.classList.toggle('in-drop', state.playing && state.active.length > 0)});
timeline.restore(); inspect(timeline.snapshot());
// stop()/start() control this timeline, not the audio; teardown() disposes it.
// Optional fireOnSeekLanding applies during playback, unlike core paused cue arming.
```

[Run the example](examples/wordpress/timeline.html) · [Read its complete source](examples/wordpress/demos/timeline.mjs).

#### 12. Recoverable quality tiers

Measured quality, manual tier selection, registry get/snapshot/teardown. Manual tier buttons demonstrate styling only; they do not fabricate low-frame-rate evidence.

```js
const quality = DanceMovesEffects.quality({id:'arc:quality', root,
  tiers:['full','constrained','minimal'], render:state => inspect(state)});
quality.setTier(2, 'manual-preview'); // Styling demonstration, NOT a measured FPS result.
inspect(DanceMovesEffects.get('arc:quality').snapshot());
inspect(DanceMovesEffects.snapshot());
DanceMovesEffects.teardown('arc:quality');
// teardownAll() is appropriate only when you own every registered effect.
```

[Run the example](examples/wordpress/quality.html) · [Read its complete source](examples/wordpress/demos/quality.mjs).

#### 13. CSS catalogue adoption

Animation/transition timing conversion, dynamic markup and ownership scope. Insert a timed element, reapply conversion and inspect its computed duration.

```js
const snapshot = DanceMoves.applyCatalogueTiming();
inspect(DanceMoves.catalogueTimingSnapshot());
inspect(DanceMovesCatalogueTiming.apply());
inspect(DanceMovesCatalogueTiming.snapshot());
// removeCatalogueAnimationScope() removes wildcard cue-reset ownership only;
// it does NOT undo converted CSS, disconnect observers or remove other scopes.
```

[Run the example](examples/wordpress/catalogue.html) · [Read its complete source](examples/wordpress/demos/catalogue.mjs).

#### 14. All nine orientation mappings

Production orientation wrapper plus synthetic desktop inputs and native phone permission UI. Choose each adapter in the selector. Synthetic slider input is explicitly untrusted; use a real phone for genuine events.

```js
// Production assets are loaded only for the built-in Page-ID map and required DOM.
// New Pages cannot choose an orientation adapter through a metadata string.
// On an eligible phone the plugin supplies the permission button automatically.
// Diagnostic-only handle (when present):
inspect(window.__ksEpkOrientationRuntime?.snapshot());
// Desktop synthetic slider tests run only in the localhost example harness.
```

[Run the example](examples/wordpress/orientation.html) · [Read its complete source](examples/wordpress/demos/orientation.mjs).

#### 15. Orientation helpers and schedulers

Screen alignment, normalisation, rolling mapper, frame scheduler and target scheduler. Helper-level controls show the numbers and bounded commits without requesting sensor permissions.

```js
const core = KSEpkOrientationCore;
const mapper = core.createRollingMapper(2000, 1.5);
const aligned = core.screenAligned({beta:10,gamma:5}, 90);
inspect(mapper.push(aligned, performance.now()));
const scheduler = core.createLatestSampleRafScheduler({
  requestFrame:requestAnimationFrame.bind(window), cancelFrame:cancelAnimationFrame.bind(window),
  now:performance.now.bind(performance), mapper, commit:(x,y,detail)=>inspect({x,y,detail})});
scheduler.receive({beta:10,gamma:5},0,performance.now());
scheduler.teardown(); // The demo also exercises every scalar and target-scheduler helper.
```

[Run the example](examples/wordpress/orientation-math.html) · [Read its complete source](examples/wordpress/demos/orientation-math.mjs).

#### 16. Legacy Clay adapter with Arcadians audio

Clay motion/settings, cues, lifecycle and snapshots. A compact educational Clay-shaped fixture uses Arcadians at 145 BPM. It does not reproduce or change the Clay release page. Rudiment selection and mounting belong to the consuming page rather than this adapter.

```js
// Only on the existing Clay-shaped/mapped page. Do not attach a second owner.
DanceMovesClayStars.setParameters({enabled:true,masterIntensity:1,particleReleaseTicks:32});
DanceMovesClayStars.setMotion({x:0.25,y:-0.25});
DanceMovesClayStars.setMotionTarget({x:0,y:0});
DanceMovesClayStars.setCueState({name:'DROP 1',type:'SECTION'});
DanceMovesClayStars.lifecycle('seeking');
inspect(DanceMovesClayStars.snapshot());
// reset() restores visuals; teardown() disposes.
```

[Run the example](examples/wordpress/clay.html) · [Read its complete source](examples/wordpress/demos/clay.mjs).

#### 17. Paper-plane ambient effect

Page-selected paper planes, compact mode, offscreen pause, snapshots and teardown. Effect metadata is paper-planes. The supplied plane atlas is from DanceMoves, not a fabricated copy.

```js
// Editor: Ambient effect → Paper planes. Requires .ks-epk containing .epk-hero.
// CSS for your generic hero: position:relative; isolation:isolate; overflow:hidden;
inspect(window.DanceMovesPaperDreams?.snapshot());
// DanceMovesPaperDreams.teardown() removes the layer. Reload to remount.
// Counts, atlas URL and effect bounds are code configuration, not separate page metadata.
```

[Run the example](examples/wordpress/planes.html) · [Read its complete source](examples/wordpress/demos/planes.mjs).

#### 18. All 15 native rudiments

Catalogue, descriptions, native sampling, pips/ticks conversion and CSS renderer. Select every pattern; inspect exact integer samples; pause, disable, reset and destroy the controller.

```js
const r = DanceMoves.rudiments; await r.ready();
inspect(r.catalogue()); inspect(r.describe('clay_background'));
inspect(r.sample('clay_background', -1)); // Exact wrapped integer pip.
inspect(r.pipsFromTicks(1)); inspect(r.pipsFromSeconds(1, DanceMoves.bpm));
const animation = r.animate({id:'arc:rudiment',root,target:subject,rudiment:'clay_background',
  clock:'audio',audio,rate:0.5,amplitude:{x:14,y:10,z:0}});
await animation.ready;
// CSS uses --dance-moves-rudiment-x/y/z. pause(), resume(), setEnabled(), reset(), refresh().
inspect(r.get('arc:rudiment').snapshot()); inspect(r.snapshot());
animation.destroy(); // teardown() is an alias; destroyAll() requires ownership of all instances.
```

[Run the example](examples/wordpress/rudiments.html) · [Read its complete source](examples/wordpress/demos/rudiments.mjs).

#### 19. Rudiment custom renderer and clocks

Canvas callback, signed rate/phase, page/audio/auto clocks, cue reset and 3D output. Switch clocks while stopped and remount. Rendering uses upstream offsets, never local motion formulas.

```js
const r = DanceMovesRudiments; await r.ready();
const animation = r.animate({id:'arc:canvas',root,target:canvas,rudiment:'helix',
  clock:'audio',audio,rate:-1,phasePips:64,css:false,resetOnCue:'DROP 1',
  render:frame => drawNativeOffset(frame.offset)});
await animation.ready;
// Define drawNativeOffset({x,y,z}); no movement formulas or second clock belong there.
// The demo compares page/audio/auto clocks, signed rate/phase and CSS-free drawing.
```

[Run the example](examples/wordpress/rudiment-canvas.html) · [Read its complete source](examples/wordpress/demos/rudiment-canvas.mjs).

#### 20. Bounded diagnostics and events

Opt-in diagnostics sink, handler IDs, diagnostic snapshots and sink removal. Diagnostics is a code-only boot option, not a page metadata key. Records are bounded and stay local.

```js
// Development only: add danceMovesConfig.diagnostics=true BEFORE core script execution.
const records=[];
DanceMoves.setDiagnosticsSink(record=>{records.push(record);if(records.length>50)records.shift();});
inspect(DanceMoves.diagnosticsEnabled());
// Give every cue/lyric/interval handler a stable {id:'release:effect'}.
DanceMoves.setDiagnosticsSink(null); // Detach. No production metadata key turns it on.
```

[Run the example](examples/wordpress/diagnostics.html) · [Read its complete source](examples/wordpress/demos/diagnostics.mjs).

#### 21. Accessibility and lifecycle

Reduced-motion/forced-colour checks, explicit disable, pause/resume, offscreen and teardown. Use browser accessibility emulation or OS settings; tab away and return. A manual disable is not media-query emulation.

```js
const r = DanceMovesRudiments; await r.ready();
const handle = r.animate({id:'arc:accessible',root,target:subject,rudiment:'sway',
  clock:'auto',audio,amplitude:30,offscreen:true});
await handle.ready;
handle.setEnabled(false); handle.setEnabled(true);
// Reduced motion/forced colours and visibility are real browser state, not demo booleans.
inspect(handle.snapshot()); handle.destroy();
```

[Run the example](examples/wordpress/accessibility.html) · [Read its complete source](examples/wordpress/demos/accessibility.mjs).

#### 22. MP3 download versus playback

Signed GET/HEAD download simulation and normal byte-range audio playback. Local-only route models the plugin response. It neither uses WordPress salts nor contacts the live site.

```html
<!-- Real Page HTML: only the explicit download anchor is rewritten by PHP. -->
<a href="/wp-content/uploads/YOUR-ARCADIANS.mp3" download>Download MP3</a>
<audio controls src="/wp-content/uploads/YOUR-ARCADIANS.mp3"></audio>
<!-- Do not reuse the signed download URL as the player source. -->
```

WordPress also supports MP4 downloads. Use the original upload URL in both the
player and the explicit download link. DanceMoves signs the link at render time.

```html
<video controls preload="metadata">
  <source src="/wp-content/uploads/2026/11/visualiser.mp4" type="video/mp4">
</video>
<a href="/wp-content/uploads/2026/11/visualiser.mp4" download>Download the visualiser</a>
```

[Run the example](examples/wordpress/downloads.html) · [Read its complete source](examples/wordpress/demos/downloads.mjs).

#### 23. Motion capture REST contract

Synthetic capture JSON, bounded local endpoint and validation error examples. No real sensor data is collected or uploaded here. This is not the production capture endpoint.

```js
// Contract preview only: do NOT post synthetic fixtures to the live site.
const example = {schema:'ks-epk-motion-recording/v1', samples:[{t:0,beta:10,gamma:5,isTrusted:false}]};
inspect(example);
// The local simulator uses /examples/wordpress/api/capture, never /wp-json/… .
// For actual captures, follow docs/api/wordpress.md and the private sensor harness.
// Uploads require administrator authorization and a fresh WordPress REST nonce.
// Keep real session nonces out of static examples and source control.
```

[Run the example](examples/wordpress/capture.html) · [Read its complete source](examples/wordpress/demos/capture.mjs).

### Release a new DanceMoves version

For 3.x, follow [the shared release guide](docs/releasing-shared.md), not the
historical 2.x procedure. Legacy 2.x maintenance remains documented in
[RELEASING.md](RELEASING.md). Validate the exact clean source commit and build all
required distributions from that identity. Every new version must have a matching
published GitHub release with verified distribution assets and checksums before
the release work is declared complete. Source changes and a local build alone
are not publication; reconcile any missing existing release first. Public tags,
release publication and deployment retain their action-time approval gates.
Upload the **packaged plugin ZIP**, not GitHub’s automatically generated source
archive. WordPress deployment and per-page metadata changes are separate actions.

### Example validation

```sh
node tests/wordpress-examples.test.cjs
python tests/test-wordpress-examples.py
php tests/wordpress-examples-configure.test.php
python tests/test-wordpress-examples-browser.py
```

The Node check is static, Python checks local HTTP/preparation, and the PHP
check uses WordPress stubs. The browser runner needs Playwright and either its
matching Chromium installation or `DANCEMOVES_BROWSER_CHANNEL=msedge` to use an
installed stable Edge channel. Browser, WordPress and physical
sensor checks are different evidence. Never interpret synthetic slider input,
manual quality selection or a simulator’s response as a real-device or live-site
pass. The machine-readable [coverage contract](examples/wordpress/coverage.json)
maps every feature to a runnable page, metadata, source and acceptance test.

<!-- END WORDPRESS EXAMPLES -->

DanceMoves is Kieran Simkin's WordPress motion/timing plugin in the wider
DanceFlow workflow. Start with the [documentation index](docs/README.md) and
[user guide](docs/guide.md). The reference covers implemented behaviour rather
than treating historical release notes as the current API contract.

| Reference | Contents |
| --- | --- |
| [Core JavaScript](docs/api/javascript.md) | All clock, interval, parser, cue, lyric, animation-scope and diagnostic methods; exact cue landings; immediate-next and next-visible lyric payloads. |
| [Shared effects](docs/api/effects.md) | `pointer`, `playbackPulse`, `cueClass`, `cueTimeline`, `spritePlayback`, `lyricStage`, `cooperativeArena`, `quality`; all options, callbacks, returned handles and registry methods. |
| [WordPress, PHP and REST](docs/api/wordpress.md) | Page metadata, helpers, editor validation, asset dependencies, hooks and full motion-capture request/response contract. |
| [Signed WordPress MP3 and MP4 downloads](docs/api/downloads.md) | Anchor rewriting, signed GET/HEAD endpoint, response headers, errors and security limits. |
| [Paper planes](docs/api/paper-planes.md) | Ambient-effect selection, hero markup, configuration, snapshot/teardown, compact mode and accessibility behaviour. |
| [Orientation and release adapters](docs/api/adapters.md) | All nine orientation mappings, helper/scheduler APIs, catalogue additions and Clay/Stars settings/lifecycle/performance. |
| [CSS and HTML](docs/api/styling.md) | Tick properties, declarative starts, lyric styling, generated classes, attributes and output state. |
| [Development and source audit](docs/development.md) | Validation, packaging boundaries and baseline selection; [source provenance](docs/source-audit.md) and [machine-readable API inventory](docs/api/surface.json). |

The full reference lives in the source checkout's `docs/`, not the existing
WordPress ZIP. Packaged readers can visit the [source repository](https://github.com/kieransimkin/DanceMoves)
and select the documentation-bearing branch. This documentation change does not
rebuild release ZIPs, alter PHP/JavaScript, or change the WordPress upgrade slug.

## Release adapters

- Page 130: Dying for a Diagnosis orientation adapter
- Page 140: Light Will Win orientation adapter
- Page 243: Presents & Chocolate orientation adapter
- Page 252: Made from the Clay and the Stars timing and visual-effects adapter
- Page 268: Fully Nocturnal orientation adapter
- Page 270: Amnesty, honestly? orientation adapter
- Page 276: Walk With Me orientation adapter
- Page 298: Dmitri My Talisman orientation adapter
- Page 839: California Screamin' orientation adapter

Page 252's visual treatment remains release-specific. DanceMoves reuses its neutral timing and input infrastructure elsewhere but does not transplant its clay, cuneiform, cloud, warm-light or button choreography to other EPKs.

While the old `Made from Clay and Stars EPK Effects` plugin is active, DanceMoves suppresses its page-252 assets and content transform. Deactivating the old plugin makes DanceMoves take over on the next request, preventing a double-loaded effect stack.

## Paper Dreams flight adapter (2.6.3)

The paper-plane renderer is a reusable page-configured DanceMoves effect. It is enabled by the `_dance_moves_effect` page property value `paper-planes`, reads tempo only from the page's `_dance_moves_bpm` property, and contains no release title, slug, page ID or hard-coded song BPM. The EPK Timing sidebar exposes both properties. Pages without the effect property do not load the plane assets.

Page 256 receives a release-scoped hero renderer derived from the verified short-form flight model. Twelve atlas-backed planes cross three depth layers through glide, climb, mush, stall, nose-drop, recovery and swoop states. The adapter uses the shared DanceMoves clock at the artist-confirmed 100 BPM, but keeps the physical interpolation continuous rather than forcing a wobble on every beat.

The painted bounds are the existing hero only. The renderer writes transforms on at most 12 pooled DOM nodes (five on compact or slow-update devices), caps decoration without changing content, pauses when hidden or offscreen, and creates no full-frame audio-timed colour layer. Reduced-motion creates no animation loop; forced-colours hides the decoration. Roll belongs only to manoeuvres, avoiding the earlier permanent oscillating wobble.

### Paper Dreams performance acceptance

- Desktop cap: 12 planes; compact/slow-update cap: 5; three relative-depth profiles.
- Hot path: transform-only writes; no geometry mutation, per-frame allocation, canvas clear, moving blur field or full-viewport repaint.
- Bounds: `.epk-hero`, never the page or viewport; all controls and copy remain above the decorative layer.
- Required checks: full/compact/static state, hidden and offscreen pause, reduced motion, forced colours, overflow, hero readability, stall-to-drop continuity and the shared performance acceptance target below.

DanceMoves gives explicit WordPress-hosted MP3 and MP4 download links a signed download URL. The endpoint returns `Content-Disposition: attachment` with `audio/mpeg` or `video/mp4`. The content filter uses WordPress's HTML Tag Processor to rewrite same-site upload anchors with a `download` attribute. Audio and video players keep their original media URLs and can use normal range playback and seeking.

Version 2.4.2 preserves exact cue landings: seeking to within 50 milliseconds of a cue arms that one cue and dispatches it once when playback starts (or immediately when seeking during playback), while ordinary scrubbing still suppresses skipped cues. Version 2.4.1 extended each playback-synchronised lyric event with the immediate next LRC entry and its exact timestamp, allowing release adapters to choreograph a preview against the existing audio clock without reparsing the LRC or creating a second timer. Version 2.4.0 added opt-in lyric pop-ups. DanceMoves parses the selected canonical LRC as inert text, follows the same master-length audio and animation-frame clock as cue timing, clears on blank cues, re-indexes after seeks, hides on pause/end, and exposes `onLyric()` plus a bubbling `dance-moves-lyric` event. The shared component is intentionally visually neutral. Every adopting EPK must add a distinct treatment derived from that song's documented visual language; enabling the checkbox without that release-specific design review is not an approved EPK workflow.

Version 2.3.6 makes automatic performance fallback recoverable. Sampling waits for load plus a five-second settling period, requires sustained poor windows, and continues in the minimal tier. Healthy windows trial one higher tier; failed trials revert with increasing cooldown. Hidden tabs and reduced motion suspend sampling. These are capability checks, so their delays do not alter the musical clock. This describes the Clay/Stars monitor. The reusable `DanceMovesEffects.quality()` controller has a separate sampling and cooldown contract; see [shared quality](docs/api/effects.md#qualityoptions).

Thresholds are relative to the fastest stable frame cadence observed in the session, including 30 Hz displays. The reference can rise but cannot fall during overload. Frame cadence alone cannot prove physical display refresh; diagnostics expose the observation. Kieran confirmed the desktop monitor operates at 30 FPS on 19 September 2026, explaining the former fixed-threshold false positive.

DanceMoves is Kieran Simkin's WordPress EPK motion runtime. Version 2.0.0 added page-level BPM, lyric-timing and cue-timing properties; a 16-ticks-per-beat musical clock; cue-driven animation resets; named cue and interval handlers; the existing seven device-orientation adapters; and the release-specific Made from the Clay and the Stars effects adapter. Version 2.1.0 moved the neutral shared EPK control and lyric-disclosure transitions onto page-resolved integer tick durations. Version 2.2.0 added catalogue-wide adoption for release-owned CSS animations, transitions, delays and timing custom properties. Version 2.3.0 confines stylesheet conversion to EPK-owned selectors and the timing variables they reference, so a mixed theme or admin stylesheet cannot transfer ownership to unrelated rules; it also carries the separately staged Clay/Stars runtime and harness refinements already present in the workspace. Version 2.3.1 raises the Clay/Stars bounded motion gain to 2x. Version 2.3.2 routes the shared permission-aware orientation runtime into that Clay/Stars adapter so physical device events actually drive its motion API while reduced motion, geometry and all other EPK systems remain unchanged. Version 2.3.3 adds measured, release-scoped adaptive performance tiers for Clay/Stars: healthy devices retain the full treatment, while only sustained low frame rate stops the expensive ambient loops and, if still necessary, removes their filters. Version 2.3.4 rate-limits orientation target writes to a two-tick cadence and lets compositor-friendly CSS transitions interpolate between them; it also adds a scoped California Screamin' adapter without changing that page's creative design.

Version 2.3.5 reconciles the Clay/Stars fallback clock and local harness with the confirmed canonical 90 BPM that the WordPress page supplies.

The WordPress plugin name is **DanceMoves**. The distributable ZIP deliberately retains the internal `kieran-epk-device-orientation` folder and entrypoint name so WordPress upgrades the installed plugin rather than installing a parallel copy.

## Adaptive Clay/Stars performance

Page 252 starts every ordinary session in the `full` profile. DanceMoves waits for the visible page to settle, measures animation-frame intervals for 1.6 seconds and uses the median interval rather than a user-agent or device-class guess. Background/hidden time and individual gaps above 250 milliseconds are discarded, so tab throttling cannot reduce the effect.

Quality decisions are relative to the fastest stable cadence observed after the visible page has loaded and settled, so a smooth 30 Hz display is not misclassified as a failed 60 Hz device. Sustained poor windows step only the release-scoped root from `full` to `constrained`, then to `minimal`. The constrained tier stops the two full-page cloud drifts, the atmosphere particle loop and the ambient gold sparkle loops while preserving their static appearance, BPM/cue behaviour, phone tilt, warm-light response and controls. The minimal tier also removes blur and screen blending from those static ambient planes. Sampling continues lightly at the lowest automatic tier; sustained healthy windows, hysteresis, probation and increasing retry delays allow one-level recovery without oscillation or restarting playback.

The selected profile is exposed as `data-dance-moves-performance="full|constrained|minimal"` on the Clay/Stars EPK root. `DanceMovesClayStars.snapshot().performance` reports the current profile, reason, measured frame-rate statistics and reduction count without retaining or transmitting samples. `prefers-reduced-motion` remains authoritative and stops the sampler as well as non-essential motion.

## Performance guidance

Treat the effect stack as one shared frame budget. A cue that is inexpensive alone can still drop frames when it starts while snow, fog, lyric motion, audio progress, pointer input and theme effects are already active. Audit the combined peak, not only each component in isolation.

| Potential issue | Typical symptom or evidence | Preferred workaround | Verification |
|---|---|---|---|
| Layout work in a frame loop | Repeated layout/recalculate-style work; movement stutters as DOM size grows | Read geometry once outside the hot path; batch remaining reads before writes; animate `transform` and `opacity`; use CSS variables for scoped state; never drive `top`, `left`, `width`, `height`, padding or border geometry every frame | Performance trace shows no recurring layout owned by the effect; element bounds and control geometry remain stable |
| Large CSS blur, filter, backdrop-filter or screen-blended plane | Sustained slowdown while a fog, warmth or glow layer moves | Replace blur with naturally feathered gradients or pre-rendered texture; remove blend modes from moving planes; confine the layer to the smallest explicit region; keep full-scene grading static | Computed style shows no avoidable moving filter/blend; declared effect bounds are smaller than the viewport; representative pixels outside the bounds remain stable |
| Per-particle canvas shadows, gradients or state changes | A cue entrance spikes when particle count rises | Batch similar particles into a few paths/alpha buckets; use halo/core fills or a small cached sprite; group by colour/composite mode; set drawing state once per batch; reserve blur for low-count, short-lived special effects | Focused old/new draw benchmark plus full-stack cue test; source audit confirms the expensive state is not changed per particle |
| Excessive particle or DOM-node count | High scripting/paint cost, garbage collection or slow style calculation | Prefer Canvas/WebGL for dense decoration; cap desktop and compact counts separately; pool/reuse objects and nodes; remove expired items promptly; reduce count before reducing essential content | Diagnostics expose active counts; mobile and desktop peaks remain within the declared caps; no detached-node growth after repeated cues |
| Oversized canvas backing store or uncapped device-pixel ratio | GPU memory/bandwidth rises sharply on high-DPI screens | Size CSS and backing dimensions separately; cap effect DPR (normally lower on compact devices); resize only when dimensions actually change; keep local effects on local canvases | Record CSS size, backing size and effective DPR at desktop/mobile breakpoints; confirm no unexpected allocation after resize |
| Full-canvas clear or repaint while idle | Canvas consumes frame time after the visible effect has ended | Start the renderer only while particles are alive; perform one terminal clear; cancel the frame handle on pause/end/teardown; do not clear an already clean canvas | Idle diagnostics show no effect-owned frame callbacks or clears; replay starts cleanly without a stale frame |
| Several independent `requestAnimationFrame` loops | Each subsystem schedules work separately and peak cue work becomes unpredictable | Share one page-level frame coordinator where practical; otherwise make every loop demand-driven, pause hidden/offscreen work and document its owner; combine snow/fog inputs rather than recomputing them | Diagnostics attribute every callback to an effect ID; hidden, paused and idle states have the expected bounded loop count |
| Per-frame allocation and formatting | Periodic garbage-collection hitch; CPU cost grows with particle count | Reuse arrays/typed arrays/objects; avoid `Array.from`, `filter`, template-string formatting, gradients and path objects in sustained hot loops; allocate finite cue bursts once and mutate in place | Allocation profile remains flat through repeated cues; heap returns to baseline after effects expire |
| Too many promoted layers or indiscriminate `will-change` | GPU memory pressure, flicker or slower compositing despite transform-only motion | Promote only actively moving bounded subjects; remove `will-change` after finite transitions when practical; avoid one composited layer per particle or lyric line | Layer inspection shows a deliberate bounded set; no increase after repeated interactions |
| Transparent overdraw across the viewport | GPU/compositor cost remains high even when elements are visually subtle | Crop canvases and effect planes to their useful area; lower overlapping translucent layer count; render opaque/static material once; avoid stacking multiple full-screen alpha surfaces | Compare the declared painted area with the viewport; full-stack trace improves when the layer is disabled without changing unrelated content |
| Cue-start workload burst | The first chorus/section frame is much slower than the steady state | Precompute deterministic geometry during idle time after load; spread particle births across a beat; avoid compiling shaders, decoding images or creating many nodes at the cue; keep the first cue path warm when safe | Capture the cue entrance separately; no long task or shader/image setup begins at the musical boundary |
| WebGL shader complexity or context loss | Low-end device falls back, turns blank or spends excessive GPU time | Keep shader iterations bounded; use modest precision where visually safe; provide a cheaper Canvas/static fallback; handle `webglcontextlost` and restore only when appropriate; never retry in a tight loop | Test WebGL, forced fallback and context-loss paths; fallback preserves content and cue timing at lower visual cost |
| Resize, pointer, scroll or orientation event storm | Input causes more updates than display frames | Store the latest finite input and commit it once on the next animation frame; debounce expensive resize reconstruction; clamp values and ignore sub-threshold sensor jitter | Event flood test produces at most one visual commit per rendered frame and no layout writes in the handler |
| Timer-based audio choreography | Drift, duplicate work after seeking, or callbacks that continue while paused | Use the shared DanceMoves audio clock and cue/interval API; re-index on seek; cancel on pause/end/teardown; do not add a second timing parser or independent high-frequency timer | Seek, pause/resume, rate-change and duplicate-suppression tests pass without changing BPM or cue timing |
| Hidden-tab throttling misread as weak hardware | Automatic quality drops after switching tabs and never recovers | Exclude hidden time and long throttled gaps; wait for visible settling; use sustained windows, hysteresis, probation and recoverable tier upgrades | Hidden/resume test neither causes a false permanent downgrade nor restarts the song |
| Competing third-party/theme animation or long task | Local microbenchmark passes but the live EPK still misses frames | Profile the rendered page with all production scripts and effects; remove duplicate adapters; defer unrelated non-essential work; prefer fewer simultaneous decorative systems | Signed-out full-stack trace identifies effect ownership; disabling the candidate alone has the expected bounded difference |
| Missing reduced-motion/static path | Low-power or motion-sensitive users still pay for decoration | Treat `prefers-reduced-motion` and the page motion switch as authoritative; avoid creating decorative loops at all; retain readable static content and cue controls | Emulated reduced motion shows no decorative frame loop, stable controls and complete content |

### Performance acceptance target

- Establish the fastest stable foreground cadence after load settles, using the actual candidate stack. A 30 Hz display is not a failed 60 Hz display.
- During steady animation, require the candidate median frame interval to remain within 20% of that stable reference and its 95th-percentile interval within 50%, unless physical-device evidence establishes a stricter release target.
- For a known 60 Hz device, aim for at least 50 rendered frames per second during the busiest sustained passage; for a known 30 Hz device, aim for at least 27. These are acceptance targets, not claims about an unknown display.
- A cue entrance must not add an effect-owned task longer than one reference frame budget. Inspect the entrance separately from the following steady loop.
- Test the full simultaneous peak at desktop, representative tablet and compact mobile sizes. Include reduced motion, hidden/resumed playback and the cheapest declared fallback tier.
- Synthetic benchmarks can compare implementations, but only an attended physical-device run or trustworthy foreground trace can establish perceptual frame-rate success.

Choose the cheapest effect that delivers the documented art direction. Prefer, in order: a transform/opacity change on one bounded element; a finite CSS transition; a small batched Canvas effect; an adaptive Canvas/WebGL system with a static fallback; and only then a sustained multi-layer renderer. Do not add another continuous full-viewport system when a local finite cue effect communicates the same idea.

## Validation and packaging

The complete test design and publication gates are in `TEST-PLAN.md`.

For every new or materially changed EPK effect, use the [checked-in development and harness workflow](docs/development.md). It covers manifest-driven controls, deterministic input/cue simulation, attributable timing, scoped CSS audits and pre-live evidence without publishing or writing to WordPress.

In the source repository, run `tools/validate.ps1 -Mode Unit` for the normal read-only validation path. It checks syntax, automated contracts, strict UTF-8 and the Clay content transform without rebuilding migration or package artifacts. Run `tools/validate.ps1 -Mode Package` only when an explicit migration/package rebuild is intended, or `tools/validate.ps1 -Mode All` for both stages. Development tests and tools remain in the repository and are intentionally excluded from the WordPress ZIP.

The validator checks PHP and JavaScript syntax, unit/contract tests, strict UTF-8, the page-252 content transform and plugin identity. Package mode additionally rebuilds migration/package artifacts and verifies the distributable ZIP layout, version and hashes. `tools/test-validator-failure.ps1` proves that a deliberate syntax failure returns non-zero and is attributed to its fixture. Both Unit and Package validation are mandatory for the exact ZIP before every WordPress upload.

After every authorised upload, arm browser exception capture before loading the public site and sweep every published EPK in the canonical catalogue. Block completion or roll back when any page emits a new syntax/uncaught exception, fails a required plugin asset, renders `&#038;&#038;` or `&amp;&amp;` inside executable inline code, or exposes only the shared cue-ready marker without its page adapter's initialization marker. This browser-native post-upload gate catches WordPress rendering corruption that local plugin-source parsing cannot see. A clean parse sweep is necessary but does not replace attended playback and motion QA.

No WordPress upload, timing-media upload, page-meta save or legacy-plugin deactivation should occur until the exact ZIP and migration manifest have action-time approval. Public verification must cover signed-out desktop, tablet and mobile rendering, Unicode, reduced motion, audio/chapter controls, cue resets, named handlers and all ten registered orientation adapters.

Verify signed-out MP3 and MP4 download links. Require a signed DanceMoves URL and HTTP 200 with the media type, `Content-Disposition: attachment`, the expected filename and the full byte count. Independently exercise player start and seek with the direct media URL and check its range response. For large MP4s, also verify a complete streamed transfer on the production host.

## Rollback

- Shared-runtime regression: reinstall the exact previously approved, compatible ZIP and verify its recorded checksum; preserve page metadata and confirm the rollback still supports the page integrations in use.
- Page-252-only regression: reactivate `Made from Clay and Stars EPK Effects` 1.0.0; DanceMoves then suppresses its page-252 adapter.
- Metadata problem: restore the Page meta revision or clear the attachment ID. Do not delete shared Media Library files without first auditing references.

## Potential problems

Start with the deployed plugin version, the browser console/network panel and the
specific API's snapshot. These are current integration checks, not a log of past
shell errors or resolved development incidents.

| Symptom | What to check | Reference |
| --- | --- | --- |
| Runtime missing, or an older version appears | Confirm the selected release/tag, Page request, footer script output, dependency order and loaded asset versions. `main` is not the 2.8.0 release baseline. | [Loading and configuration](docs/api/javascript.md#loading-globals-and-types) |
| Cues or lyrics do not appear | Verify the selected UTF-8 timing attachment, bracketed timestamps, successful fetch and master-duration match. Call `discoverAudio()` for deliberately inserted players. A final status of `none` can mask a fetch failure: inspect the request and entry counts. | [Audio discovery](docs/api/javascript.md#audio-discovery-and-playback) |
| A chapter landing or resumed section has the wrong visual state | Core LRC subscriptions arm one cue within 50 ms. Shared timelines instead reconstruct active intervals and default to no landing callbacks; use their render state for persistent section styling. Do not replay skipped transient cues to restore a section. | [Cue timelines](docs/api/effects.md#cuetimelineoptions) |
| Custom lyric styling fails, or remains visible on pause | The generated layer is a direct child of `body`, not `.ks-epk`. Use `nextVisible*` only for a nonblank preview; preserve blank clear cues. Custom renderers must handle pause/end separately. | [Lyric styling](docs/api/styling.md), [lyric events](docs/api/javascript.md) |
| A document-level adapter never mounts, or `lyricStage()` stays `waiting-for-popover` while the popover exists | Versions before 3.0.5 could keep scoped readiness events from document listeners and could confine WordPress compatibility lookups to the EPK root even though the lyric popover is under `body`. Use 3.0.5 or later; verify a bubbling `dance-moves-*-ready` event, native document lookup in WordPress mode, three generated lyric lines and the adapter-specific ready marker. | [Shared effects loading](docs/api/effects.md#loading-and-ready-event) |
| Phone motion is absent | Check the adapter's root, mobile/sensor/secure-context gates, user permission and reduced-motion state. Verify real sensor events on the intended device; a synthetic event is not physical-device evidence. | [Orientation runtime](docs/api/adapters.md) |
| Paper planes are absent or obscure the hero | Save Ambient effect = Paper planes, provide `.ks-epk .epk-hero`, verify the atlas request and hero containment/stacking. Reduced-motion and forced-colour CSS intentionally hide decoration; offscreen/hidden state pauses flight. | [Paper-plane requirements](docs/api/paper-planes.md) |
| A cooperative arena is absent, stops, or overlaps readable content | Verify non-empty sprite arrays, a measured bounded stage, the controller snapshot, intersection/visibility state and quality tier. Reduced-motion and forced-colour preferences intentionally pause it. Stacking, opacity and sprite sizing belong to the release page, which must keep the arena behind content. | [Cooperative arena](docs/api/effects.md#cooperativearenaoptions) |
| Animation slows down or quality appears stuck | Measure the full visible page after load, inspect the active controller's snapshot and remove duplicate effect owners. Shared `quality()` and Clay/Stars use different thresholds and recovery rules; neither is a physical refresh-rate detector. | [Shared quality](docs/api/effects.md#qualityoptions), [Clay/Stars](docs/api/adapters.md) |
| An MP3 or MP4 opens inline or its download returns 404 | Check the explicit `<a download>` in main Page content, the signature and the readable local upload. Keep the original upload URL in the player. | [Download endpoint](docs/api/downloads.md) |
| Validation fails in a fresh checkout | Use the documented Unit coordinator and check the named missing fixture or hash mismatch. Build required previews from approved canonical inputs; do not weaken a failing assertion or treat a missing browser/device run as a pass. | [Development prerequisites and gates](docs/development.md) |
| Browser validation says the Playwright executable does not exist | Each Playwright version requires matching browser binaries. Install its pinned Chromium, or set `DANCEMOVES_BROWSER_CHANNEL=msedge` when stable Edge is already installed; record the channel in browser evidence. Do not report a browser pass from static checks. | [Playwright browser requirements](https://playwright.dev/docs/browsers) |
| A local HTTP fixture test aborts once with `ConnectionAbortedError [WinError 10053]` on Windows | Record the exact failing fixture, keep the assertion unchanged, then rerun that focused test once. CPython defines 10053 as a locally aborted connection; if the focused test passes unchanged, record the original as a transient host/network-stack interruption and continue the remaining suite. Repeated failures are not transient and require diagnosis. Verified 2026-10-07 with the 16-case WordPress example test passing unchanged after the one abort. | [CPython Windows socket errors](https://docs.python.org/3/library/errno.html), [CPython `ConnectionAbortedError`](https://docs.python.org/3/library/exceptions.html#ConnectionAbortedError) |
| A page-owned rudiment adapter waits forever when its inline script precedes the footer runtime | Native rudiment compilation is intentionally lazy, so `dance-moves-rudiments-ready` cannot bootstrap the first consumer. Listen once for the bubbling generic `dance-moves-ready` event, then call `animate()` or `ready()`; use the native-ready event only to observe compilation already in progress. | [Rudiment consumer integration](RUDIMENTS-API.md#consumer-owned-page-integration) |

For a new issue, record the plugin commit/version, affected API or page root,
minimal reproduction, expected/actual result and relevant evidence. Do not put
one-off command mistakes, private workspace paths or resolved incident diaries
back into this section. Existing release and deployment history remains in Git,
`migration/` and `qa/`.

## WordPress.org publication

The release workflow can update the WordPress.org directory automatically after a validated release tag. Initial directory submission and human approval remain required. After approval, configure repository variables `WPORG_PLUGIN_APPROVED=true` and `WPORG_PLUGIN_SLUG` with the directory-assigned slug, plus `WPORG_SVN_USERNAME` and `WPORG_SVN_PASSWORD` secrets in the `wordpress-org` environment. New tags publish the exact artifacts built by their successful release run. When approval arrives for an existing immutable release, dispatch from `main` with the exact stable tag and `publish_existing_wordpress_release=true`; that route downloads the released WordPress ZIP, manifest and checksums, verifies the complete payload, and publishes those approved bytes without applying newer build steps to historical source. It remains disabled while the initial submission is queued; it does not install the plugin on a website. Website: https://kieransimkin.co.uk/danceflow/

## Agents and contributors

Agents using DanceMoves should inspect its available capabilities, use them fully where they fit the task, and look for useful improvements wherever possible. When a required feature is missing, or a reusable reliability, usability, performance or documentation gap is found, improve this tool rather than maintaining a separate workaround. If no worthwhile change is justified, explain why.

Submit every improvement as a pull request to [DanceMoves](https://github.com/kieransimkin/DanceMoves/pulls), with relevant tests, documentation and a reproducible example. Follow [CONTRIBUTING.md](CONTRIBUTING.md) and [AGENTS.md](AGENTS.md) for the contribution and validation workflow.

Project website: [https://kieransimkin.co.uk/danceflow/](https://kieransimkin.co.uk/danceflow/).

## Agent guidance releases

Source-only agent guidance releases use `readme-policy-vMAJOR.MINOR.PATCH` tags
and contain the updated instructions with a source manifest and checksums.
They version the documentation policy independently of the runtime packages.
The runtime release workflow accepts tags starting with `v` and then verifies
the exact semantic version and immutable source before building and publishing
packages. Guidance release events skip that workflow's build and publishing jobs.

## Existing WordPress recipes and 2.x reference material

The examples below remain useful. Their historical provenance/version notes
refer to their original 2.9.0 authoring baseline. Current build/initialisation
instructions are in the shared-library guides above. The 23-page WordPress
simulator now imports the same library as the new React/Next frontends.

## Cross-platform repository bytes

The root `.gitattributes` stores and checks out text as LF on every platform;
declared binary media, archives, fonts, native libraries and model formats remain
byte-exact. Hashes must consume canonical checkout bytes, including LF-normalised
LRC timing files, rather than depend on `core.autocrlf`.

This repository-byte policy has no interface whose screenshot or video would add
verification value. `git ls-files --eol`, package/hash checks and CI are the evidence.

<!-- BEGIN WORDPRESS EXAMPLES -->

### Independent media on WordPress release pages

On a full-canvas EPK, play an alternate native edit or an embedded YouTube clip and inspect the active element in browser developer tools. Run the following while playing, then seek and run it again.

~~~js
const media = document.querySelector('[data-dm-playing="true"]');
console.table(['--dm-media-seconds', '--dm-media-phase'].map(property => ({
  property, value: media?.style.getPropertyValue(property)
})));
~~~

The first value follows player seconds. The second is the fractional beat from the audio clock at the configured tempo. Pause clears both, as do reduced motion and forced colours. This supplies timing for page-specific artwork only. Verify the tempo of alternate edits independently and supply an explicit mapping for master cues or lyrics. YouTube frames may reload once to enable the iframe API. The observer reuses existing API players when available.

### Live Julia fractals

Use a dedicated transparent WebGL canvas. The renderer takes absolute frame values, so a seek returns to the same shape. It creates no timer or playback source. Call it from an existing motion callback and skip drawing while hidden or reduced motion is enabled.

```js
const field = runtime.effects.juliaFractal(canvas)
function draw(frame) {
  const beat = frame.sourceBeats
  field?.render({
    center: [-0.8, 0.156], orbitRadius: 0.004, phase: beat / 16,
    twist: 0.7 * Math.sin(Math.PI * beat / 4), rotation: beat * Math.PI / 32,
    zoom: 1, iterations: 64, escapeRadius: 4, tint: [0.4, 0.7, 1]
  })
}
// Call field?.destroy() when unmounting.
```

This implements the quadratic Julia subset of [FrameRudiments](https://github.com/kieransimkin/FrameRudiments) escape fields. The complex constant follows a circular orbit measured in turns. Rotation uses radians and twist adds logarithmic radial winding. Tint uses normalized RGB. Defaults are the centre above, zero orbit, phase, rotation and twist, unit zoom, white, 96 iterations (limited to 1–128) and escape radius 4 (minimum 2). GPU floating point and shading differ from offline output. Choose a modest canvas backing size for mobile. Creation returns null if WebGL or shader linking is unavailable. Rendering returns false during context loss or after destruction.
![Three WebGL renders of the same Julia field with twist at minus one, zero and plus one](docs/julia.png)
