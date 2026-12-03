/// Which features the server has switched on for this app, delivered inside
/// the app-check payload as `features: { <slug>: {enabled, min_app_version} }`.
///
/// Contract:
/// * a slug with no row is **open** — an old server that never sends
///   `features`, or a feature the panel never touched, behaves exactly as
///   before;
/// * `enabled: false` closes the feature;
/// * `min_app_version` (an int build number) closes it on builds older than
///   that, so a feature can ship ahead of the app builds that understand it;
/// * a malformed row is ignored (treated as no row) — a panel typo can never
///   close a feature.
class AppFeatures {
  AppFeatures._();

  static Map<String, _FeatureRow> _rows = const {};

  /// Replaces the whole table with what [raw] (the decoded `features` value)
  /// says. Anything that is not a map empties the table, so a server that
  /// stops sending `features` reopens everything.
  static void applyFromJson(Object? raw) {
    if (raw is! Map) {
      _rows = const {};
      return;
    }
    final next = <String, _FeatureRow>{};
    raw.forEach((key, value) {
      if (key is! String || value is! Map) return;
      final enabled = value['enabled'];
      final minVersion = value['min_app_version'];
      next[key] = _FeatureRow(
        enabled: enabled is bool ? enabled : true,
        minAppVersion: minVersion is int
            ? minVersion
            : (minVersion is num ? minVersion.toInt() : null),
      );
    });
    _rows = next;
  }

  /// Whether [slug] is open on a build numbered [appBuild]. [appBuild] null
  /// means "unknown build": the minimum-version rule is skipped.
  static bool isEnabled(String slug, {int? appBuild}) {
    final row = _rows[slug];
    if (row == null) return true;
    if (!row.enabled) return false;
    final min = row.minAppVersion;
    if (min != null && appBuild != null && appBuild < min) return false;
    return true;
  }

  /// Whether [slug] is installed on the server AND open: a row that says `enabled`.
  /// Unlike [isEnabled] a missing row means closed, not open. For surfaces that must not
  /// appear on a server that never mentioned the feature (the home tabs on an empty base).
  static bool isInstalledAndOpen(String slug, {int? appBuild}) {
    final row = _rows[slug];
    if (row == null || !row.enabled) return false;
    final min = row.minAppVersion;
    if (min != null && appBuild != null && appBuild < min) return false;
    return true;
  }

  /// Test seam: back to "everything open".
  static void reset() => _rows = const {};
}

class _FeatureRow {
  const _FeatureRow({required this.enabled, this.minAppVersion});

  final bool enabled;
  final int? minAppVersion;
}
