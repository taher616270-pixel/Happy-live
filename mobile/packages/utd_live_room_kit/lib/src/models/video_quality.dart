import 'package:utd_media_client/utd_media_client.dart';

import '../core/device_class.dart';

/// Video publish quality for the local camera (host and guests).
///
/// Selects the capture resolution AND the publish encoding (max bitrate /
/// framerate) applied to every local camera track: the host self-preview →
/// Go Live path, `setCameraEnabled(true)`, guest go-live, and the SDK's
/// reconnect re-publish.
///
/// Set it via [UTDLiveRoomConfig.videoQuality] (or
/// [UTDRoomController.setVideoQuality] BEFORE `connect`). The default is
/// [auto].
///
/// ## The numbers, and why they moved (2026-09-06)
///
/// This ladder used to top out at 720p / 30 fps / 1.7 Mbps and default to it. With
/// simulcast that is **2.31 Mbps of uplink — about 1 GB per hour** for a host, and a
/// full-screen viewer pulling the top layer spends ~765 MB an hour. Measured against
/// Zego's shipped Flutter kit, which publishes **360p / 600 kbps / 15 fps** for host,
/// co-host and audience alike, we were sending roughly four times the data and asking
/// for twice the encoder work — for the same product, on an audience whose phones are
/// weaker and whose data is metered.
///
/// So every tier lost frame rate (30 fps buys very little on a talking-head stream and
/// costs encoder time linearly) and the default became [auto]. What we keep, and what
/// Zego's kit has no answer for at all, is simulcast plus adaptive stream: a 104×150
/// guest tile here pulls the 180p layer, where in their kit the same thumbnail decodes
/// the full stream.
enum UTDVideoQuality {
  /// Chosen from the device at connect: [low] on a weak phone, [sd] otherwise.
  ///
  /// The default, and the reason this kit does not need the caller to know anything
  /// about the handset. Never resolves above [sd] — moving up is an explicit choice
  /// the app makes, not one a core count makes for it.
  auto,

  /// 360p (640×360) — 500 kbps, 20 fps. Roughly Zego's shipped default, plus a 180p
  /// layer they do not have. The floor for weak devices and poor networks.
  low,

  /// 540p (960×540) — 900 kbps, 20 fps. What [auto] picks on a normal phone.
  sd,

  /// 720p HD (1280×720) — 1.4 Mbps, 24 fps. Opt-in. Was the old default; the frame
  /// rate came down from 30 because the encoder cost scales with it directly.
  hd,

  /// 1080p Full HD (1920×1080) — 2.5 Mbps, 24 fps. Opt-in, and heavy: it needs a
  /// strong uplink and it will heat the publisher's phone.
  fullHd,
}

extension UTDVideoQualityParams on UTDVideoQuality {
  /// This tier with [auto] already resolved against the device. Every consumer of
  /// the parameters below goes through here, so [auto] never leaks downstream.
  UTDVideoQuality get resolved {
    if (this != UTDVideoQuality.auto) return this;
    return switch (UTDDeviceClass.detect()) {
      UTDDeviceClass.weak => UTDVideoQuality.low,
      UTDDeviceClass.mid || UTDDeviceClass.strong => UTDVideoQuality.sd,
    };
  }

  /// The capture/encoding preset (16:9) for this tier.
  ///
  /// These are our own numbers, not the media engine's presets: the engine's table is
  /// tuned for desktop broadband (30 fps, 1.7 Mbps at 720p) and using it was how the
  /// old default got there.
  VideoParameters get parameters => switch (resolved) {
        UTDVideoQuality.auto => throw StateError('unreachable: resolved'),
        UTDVideoQuality.low => const VideoParameters(
            description: 'utd_h360_169',
            dimensions: VideoDimensions(640, 360),
            encoding: VideoEncoding(maxFramerate: 20, maxBitrate: 500 * 1000),
          ),
        UTDVideoQuality.sd => const VideoParameters(
            description: 'utd_h540_169',
            dimensions: VideoDimensions(960, 540),
            encoding: VideoEncoding(maxFramerate: 20, maxBitrate: 900 * 1000),
          ),
        UTDVideoQuality.hd => const VideoParameters(
            description: 'utd_h720_169',
            dimensions: VideoDimensions(1280, 720),
            encoding: VideoEncoding(maxFramerate: 24, maxBitrate: 1400 * 1000),
          ),
        UTDVideoQuality.fullHd => const VideoParameters(
            description: 'utd_h1080_169',
            dimensions: VideoDimensions(1920, 1080),
            encoding: VideoEncoding(maxFramerate: 24, maxBitrate: 2500 * 1000),
          ),
      };

  /// Simulcast layers published UNDER the primary encoding, so the SFU can serve a
  /// small tile without the publisher sending — or the viewer decoding — the full
  /// stream. [low] publishes one extra layer; anything above it publishes two.
  ///
  /// This is the part of the ladder worth protecting. A guest tile is 104×150, and
  /// adaptive stream asks the SFU for the layer that fits it: ~120 kbps rather than
  /// the primary. Without these layers every viewer would pull the primary encoding
  /// no matter how small the tile.
  List<VideoParameters> get simulcastLayers {
    const l180 = VideoParameters(
      description: 'utd_h180_169',
      dimensions: VideoDimensions(320, 180),
      encoding: VideoEncoding(maxFramerate: 15, maxBitrate: 120 * 1000),
    );
    const l360 = VideoParameters(
      description: 'utd_h360_169',
      dimensions: VideoDimensions(640, 360),
      encoding: VideoEncoding(maxFramerate: 20, maxBitrate: 400 * 1000),
    );
    // [low] IS 360p, so a 360p layer under it would duplicate the primary.
    return resolved == UTDVideoQuality.low ? [l180] : [l180, l360];
  }

  /// The tier one step down, for shedding when the connection degrades. The floor is
  /// [low] — below it the picture stops being worth sending at all.
  UTDVideoQuality get lower => switch (resolved) {
        UTDVideoQuality.fullHd => UTDVideoQuality.hd,
        UTDVideoQuality.hd => UTDVideoQuality.sd,
        _ => UTDVideoQuality.low,
      };
}
