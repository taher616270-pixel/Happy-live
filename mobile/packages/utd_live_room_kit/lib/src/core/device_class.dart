import 'dart:io';

import 'package:flutter/foundation.dart' show kIsWeb;

/// How much video work this device can be asked to do.
///
/// WHY this exists. Every user used to get the same publish settings — 720p at 30
/// fps — whether they were on a flagship or on the 2 GB phone most of our customers'
/// users actually own. Everything downstream (simulcast, adaptive stream, the SFU's
/// allocator) then spends its time reacting to a choice that was wrong from the first
/// frame. Choosing correctly at connect is cheaper than correcting continuously.
///
/// It is deliberately CONSERVATIVE. The cost of guessing too low is slightly softer
/// video; the cost of guessing too high is a phone that overheats and drops frames
/// while burning the user's data. So [strong] requires real evidence and everything
/// unrecognised lands in [mid].
///
/// It is deliberately DEPENDENCY-FREE. `Platform.numberOfProcessors` comes from
/// `dart:io`, so this adds nothing to a consumer's build. Core count is a coarse
/// signal — a budget octa-core of small cores reads as [strong] — which is exactly
/// why the ladder never asks a [strong] device for more than 720p at 24 fps, and why
/// [UTDDeviceClass.override] exists for a host app that knows better.
enum UTDDeviceClass {
  /// Four cores or fewer. The floor of the market: 360p is the ceiling here.
  weak,

  /// Everything unrecognised. The safe default.
  mid,

  /// Eight or more cores. Still capped well below what the hardware could do.
  strong;

  /// Set by the host app when it knows the device better than a core count does
  /// (it may have a model allowlist, a remote config, or its own benchmark).
  /// `null` — the default — means [detect] decides.
  static UTDDeviceClass? override;

  /// The class for this device. Cheap enough to call per connect; no caching, so a
  /// host app that sets [override] mid-session is honoured on the next connect.
  static UTDDeviceClass detect() {
    final forced = override;
    if (forced != null) return forced;
    // Desktop and web are not the constrained case this ladder exists for.
    if (kIsWeb || (!Platform.isAndroid && !Platform.isIOS)) return UTDDeviceClass.strong;
    final cores = Platform.numberOfProcessors;
    if (cores <= 4) return UTDDeviceClass.weak;
    if (cores >= 8) return UTDDeviceClass.strong;
    return UTDDeviceClass.mid;
  }
}
