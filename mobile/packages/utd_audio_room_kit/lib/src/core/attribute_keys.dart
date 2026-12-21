/// Keys of the participant attributes the kit itself knows about.
///
/// The name-colour key is `ncolor` (6 characters). The engine accepts keys of
/// at most 8 characters in the attributes it writes, and the earlier key
/// `name_color_name` is 15. Writes use `ncolor`; reads take `ncolor` and fall
/// back to `name_color_name`, so a peer on an older kit still shows its colour.
class UTDAttributeKeys {
  UTDAttributeKeys._();

  /// Current key of the name colour.
  static const String nameColor = 'ncolor';

  /// Key written by kits before this change. Still read, no longer written.
  static const String legacyNameColor = 'name_color_name';

  /// The name colour in [attributes]: `ncolor`, else `name_color_name`, else
  /// null. A blank value counts as missing.
  static String? readNameColor(Map<String, String> attributes) {
    final v = attributes[nameColor];
    if (v != null && v.isNotEmpty) return v;
    final old = attributes[legacyNameColor];
    return (old != null && old.isNotEmpty) ? old : null;
  }

  /// [attributes] as the kit publishes them: a `name_color_name` entry is
  /// published as `ncolor` (an explicit `ncolor` wins). Other keys (`fr`,
  /// `frt`, `avatar`, `name`, ...) are untouched. Returns the same map when
  /// there is nothing to rename.
  static Map<String, String> forPublish(Map<String, String> attributes) {
    if (!attributes.containsKey(legacyNameColor)) return attributes;
    final out = Map<String, String>.of(attributes);
    final old = out.remove(legacyNameColor);
    if (old != null &&
        old.isNotEmpty &&
        !(out[nameColor]?.isNotEmpty ?? false)) {
      out[nameColor] = old;
    }
    return out;
  }
}
