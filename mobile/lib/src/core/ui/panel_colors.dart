import 'dart:convert';
import 'dart:math' as math;

import 'package:general/src/core/base/look.dart';
import 'package:general/src/core/base/theme_palette.dart';
import 'package:general/src/core/base/theme_roles.dart';
import 'package:general/src/core/index.dart';

/// The names of the colour roles the control panel owns (contract v1, `panel-colors-contract.md`).
/// A role has one value for the light look and one for the dark look.
abstract final class PanelRoles {
  static const List<String> avatarInitials = <String>[
    'avatar_initials_1',
    'avatar_initials_2',
    'avatar_initials_3',
    'avatar_initials_4',
    'avatar_initials_5',
    'avatar_initials_6',
    'avatar_initials_7',
    'avatar_initials_8',
  ];

  static const List<String> all = <String>[
    'background',
    'background_alt',
    'background_end',
    'card',
    'surface_alt',
    'field',
    'border',
    'border_strong',
    'text',
    'text_secondary',
    'icon',
    'on_primary',
    'on_dark',
    'primary',
    'secondary',
    'tertiary',
    'header',
    'header_band',
    'on_header',
    'nav_background',
    'nav_active',
    'nav_inactive',
    'danger',
    'danger_ink',
    'success',
    'success_ink',
    'warning',
    'info',
    'message_read_tick',
    'alert_strip',
    'checkbox',
    'checkbox_check',
    'gold',
    'gold_deep',
    'signal',
    'amber',
    'amber_deep',
    'orange',
    'orange_deep',
    'scrim',
    'cover_glass',
    'glow_1',
    'glow_2',
    'glow_3',
    'backdrop_top',
    'backdrop_bottom',
    'avatar_placeholder',
    ...avatarInitials,
    'shimmer_base',
    'shimmer_highlight',
    'primary_edge',
  ];

  /// What a role the panel's answer lacks is filled from: the roles of the SAME answer (and the same look) that stand nearest to
  /// it, best first, and the first one the answer carries is taken as it is. The app names no colour of its own, so a role is
  /// only ever another role's colour. A role added to [all] must be added here too (a test pins it).
  ///
  /// Every family ends on the brand colour and the brand colour on `text`, so an answer that carries at least one surface and one
  /// text colour fills the rest; a look the answer lacks altogether is the other look. The same role of the other look is the
  /// last resort for a single role.
  static final Map<String, List<String>> nearest = {
    // The page and the surfaces on it.
    'background': ['background_alt', 'background_end', 'surface_alt', 'card', 'nav_background', 'header'],
    'background_alt': ['background', 'background_end', 'surface_alt', 'nav_background', 'card', 'header'],
    'background_end': ['background', 'background_alt', 'surface_alt', 'card', 'nav_background', 'header'],
    'card': ['surface_alt', 'field', 'nav_background', 'background', 'background_alt', 'header'],
    'surface_alt': ['card', 'field', 'background_alt', 'background', 'nav_background', 'header'],
    'field': ['card', 'surface_alt', 'nav_background', 'background', 'background_alt', 'header'],
    'nav_background': ['card', 'header', 'background_alt', 'background', 'surface_alt', 'field'],
    'header': ['header_band', 'nav_background', 'card', 'background', 'background_alt', 'surface_alt'],
    'header_band': ['header', 'nav_background', 'card', 'background', 'background_alt', 'surface_alt'],
    // Lines and skeletons: the ones that look most alike first.
    'border': ['shimmer_base', 'border_strong', 'avatar_placeholder', 'text_secondary', 'nav_inactive'],
    'border_strong': ['border', 'avatar_placeholder', 'nav_inactive', 'text_secondary', 'shimmer_base'],
    'shimmer_base': ['border', 'avatar_placeholder', 'surface_alt', 'card', 'border_strong'],
    'shimmer_highlight': ['card', 'surface_alt', 'background', 'shimmer_base', 'field'],
    'avatar_placeholder': ['shimmer_base', 'border', 'border_strong', 'surface_alt', 'nav_inactive'],
    // Text and icons. Only text colours stand in for a text colour: a line or a surface that is read as text would be unreadable.
    'text': ['icon', 'text_secondary'],
    'text_secondary': ['text', 'icon'],
    'icon': ['text', 'text_secondary'],
    'nav_inactive': ['text_secondary', 'icon', 'border_strong', 'text'],
    // Text drawn on a colour (see [drawnOn]; these are used while the colour it sits on is missing too).
    'on_primary': ['checkbox_check', 'card', 'text', 'background'],
    'checkbox_check': ['on_primary', 'card', 'text', 'background'],
    'on_header': ['text', 'card', 'background'],
    'on_dark': ['card', 'text', 'background'],
    // The brand.
    'primary': ['nav_active', 'checkbox', 'glow_1', 'primary_edge', 'tertiary', 'secondary', 'info', 'text'],
    'secondary': ['info', 'glow_2', 'tertiary', 'primary', 'nav_active', 'text'],
    'tertiary': ['primary', 'glow_3', 'secondary', 'nav_active', 'info'],
    'primary_edge': ['primary', 'checkbox', 'nav_active', 'tertiary', 'glow_1'],
    'nav_active': ['primary', 'checkbox', 'tertiary', 'primary_edge', 'glow_1'],
    'checkbox': ['primary', 'nav_active', 'tertiary', 'primary_edge', 'glow_1'],
    'info': ['secondary', 'glow_2', 'tertiary', 'primary'],
    'message_read_tick': ['info', 'secondary', 'glow_2', 'primary'],
    'glow_1': ['primary', 'checkbox', 'nav_active', 'tertiary'],
    'glow_2': ['secondary', 'info', 'tertiary', 'primary'],
    'glow_3': ['tertiary', 'primary', 'secondary', 'nav_active'],
    // The fixed dark surface behind the welcome screen, and the layers over content (see [layerAlpha]).
    'backdrop_top': ['backdrop_bottom', 'secondary', 'primary', 'text'],
    'backdrop_bottom': ['backdrop_top', 'secondary', 'primary', 'text'],
    'scrim': ['cover_glass', 'backdrop_bottom', 'backdrop_top', 'text'],
    'cover_glass': ['scrim', 'backdrop_bottom', 'backdrop_top', 'text'],
    // Meanings that keep a hue: error, done, caution.
    'danger': ['danger_ink', 'signal', 'alert_strip', 'warning', 'orange_deep', 'orange', 'primary'],
    'danger_ink': ['danger', 'signal', 'alert_strip', 'warning', 'orange_deep', 'orange', 'primary'],
    'signal': ['danger', 'danger_ink', 'alert_strip', 'orange_deep', 'orange', 'primary'],
    'alert_strip': ['danger', 'danger_ink', 'signal', 'orange_deep', 'primary'],
    'success': ['success_ink', 'primary'],
    'success_ink': ['success', 'primary'],
    'warning': ['orange', 'orange_deep', 'amber_deep', 'gold_deep', 'amber', 'gold', 'primary'],
    // Coin, VIP and wealth artwork.
    'gold': ['gold_deep', 'amber', 'amber_deep', 'orange', 'warning', 'primary'],
    'gold_deep': ['gold', 'amber_deep', 'amber', 'orange_deep', 'warning', 'primary'],
    'amber': ['gold', 'amber_deep', 'gold_deep', 'orange', 'warning', 'primary'],
    'amber_deep': ['amber', 'gold_deep', 'gold', 'orange_deep', 'warning', 'primary'],
    'orange': ['orange_deep', 'amber_deep', 'warning', 'gold_deep', 'amber', 'primary'],
    'orange_deep': ['orange', 'amber_deep', 'warning', 'gold_deep', 'amber', 'primary'],
    // The eight letter discs: the ones of the same brand colour first (odd = primary, even = secondary).
    for (var n = 1; n <= 8; n++) 'avatar_initials_$n': _initialsAround(n),
  };

  static List<String> _initialsAround(int n) => [
        for (final step in const [2, 4, 6, 1, 3, 5, 7]) 'avatar_initials_${(n - 1 + step) % 8 + 1}',
        if (n.isOdd) 'primary' else 'secondary',
        'text',
      ];

  /// The roles that are a text or a mark drawn ON another role: `{role: (the role it sits on, what to pick from)}`. One that is
  /// missing takes the most legible of those candidates on that role (the way the panel's own calculation picks it), because a
  /// name alone could put dark text on a dark bar. Only used while the role it sits on is in the answer.
  static const Map<String, (String, List<String>)> drawnOn = {
    'on_primary': ('primary', ['checkbox_check', 'card', 'text', 'background']),
    'checkbox_check': ('checkbox', ['on_primary', 'card', 'text', 'background']),
    'on_header': ('header', ['text', 'card', 'background']),
    'on_dark': ('backdrop_bottom', ['card', 'text', 'background']),
  };

  /// The two roles that are a see-through layer, with the alpha (0-255) the panel gives them. One filled from a solid colour takes
  /// this alpha, so a missing scrim never turns into a solid curtain.
  static const Map<String, int> layerAlpha = {'scrim': 0x66, 'cover_glass': 0x59};
}

/// What one panel answer builds: both looks, every role filled, and which roles (`light.card`, `dark.scrim`) the answer did not
/// carry and were filled from the nearest role of the same answer.
typedef PanelLooks = ({PanelPalette light, PanelPalette dark, List<String> filled});

/// Every role of one look (light or dark), fully filled.
class PanelPalette {
  final Map<String, Color> _colors;

  const PanelPalette._(this._colors);

  /// Reads the two looks of one answer (`{role: '#RRGGBB'}` each). A role that is missing or not a colour keeps its value from
  /// the look in force ([baseLight], [baseDark]); one that is still without is filled from the nearest role of the same answer
  /// ([PanelRoles.nearest]); a look the answer lacks altogether (and no look in force) is the other look. Null when that cannot
  /// complete the palette: an answer with no surface or no text colour in either look has nothing legible to fill the rest from.
  static PanelLooks? parseLooks(
    Object? lightJson,
    Object? darkJson, {
    PanelPalette? baseLight,
    PanelPalette? baseDark,
  }) {
    final looks = [_read(lightJson, baseLight), _read(darkJson, baseDark)];
    final bare = [for (final look in looks) look.isEmpty];
    final filled = <String>[];
    if (!(bare[0] && bare[1])) {
      void put(int i, String role, Color color) {
        looks[i][role] = color;
        filled.add('${_name(i)}.$role');
      }

      // 1. the nearest role the answer itself carries; 2. for what is left, the nearest one filled in step 1 (a role whose every
      // neighbour is missing too); 3. the text drawn on a colour, once the colours it sits on are there.
      final carried = [for (final look in looks) Map<String, Color>.of(look)];
      final plain = [for (final role in PanelRoles.all) if (!PanelRoles.drawnOn.containsKey(role)) role];
      for (final from in [carried, looks]) {
        for (var more = true; more;) {
          more = false;
          for (var i = 0; i < looks.length; i++) {
            if (bare[i]) continue;
            for (final role in plain) {
              if (looks[i].containsKey(role)) continue;
              final color = _nearest(role, from[i], from[1 - i]);
              if (color == null) continue;
              put(i, role, color);
              more = true;
            }
          }
        }
      }
      for (var i = 0; i < looks.length; i++) {
        if (bare[i]) continue;
        for (final role in PanelRoles.drawnOn.keys) {
          if (looks[i].containsKey(role)) continue;
          final color = _nearest(role, looks[i], looks[1 - i]);
          if (color != null) put(i, role, color);
        }
      }
      for (var i = 0; i < looks.length; i++) {
        if (!bare[i]) continue;
        looks[i].addAll(looks[1 - i]);
        filled.addAll([for (final role in PanelRoles.all) '${_name(i)}.$role']);
      }
    }
    if (looks.any((look) => look.length < PanelRoles.all.length)) return null;
    return (
      light: PanelPalette._(Map.unmodifiable(looks[0])),
      dark: PanelPalette._(Map.unmodifiable(looks[1])),
      filled: filled,
    );
  }

  static String _name(int look) => look == 0 ? 'light' : 'dark';

  /// The roles [json] carries as colours, each missing one from [base].
  static Map<String, Color> _read(Object? json, PanelPalette? base) {
    final raw = json is Map ? json : const {};
    final colors = <String, Color>{};
    for (final role in PanelRoles.all) {
      final value = raw[role];
      final color = (value is String ? Methods.safeHexColor(value) : null) ?? base?._colors[role];
      if (color != null) colors[role] = color;
    }
    return colors;
  }

  /// The colour [role] takes when [look] lacks it: a colour [look] already has, or the same role of [other]. Null when there is none.
  static Color? _nearest(String role, Map<String, Color> look, Map<String, Color> other) {
    final over = PanelRoles.drawnOn[role];
    final ground = over == null ? null : look[over.$1];
    if (over != null && ground != null) {
      Color? best;
      for (final name in over.$2) {
        final candidate = look[name];
        if (candidate != null && (best == null || _contrast(candidate, ground) > _contrast(best, ground))) best = candidate;
      }
      if (best != null) return best;
    }
    for (final name in PanelRoles.nearest[role] ?? const <String>[]) {
      final candidate = look[name];
      if (candidate == null) continue;
      final alpha = PanelRoles.layerAlpha[role];
      return alpha != null && candidate.a >= 1 ? candidate.withAlpha(alpha) : candidate;
    }
    return other[role];
  }

  /// The WCAG contrast ratio of two colours (1 to 21).
  static double _contrast(Color a, Color b) {
    final la = a.computeLuminance();
    final lb = b.computeLuminance();
    return (math.max(la, lb) + 0.05) / (math.min(la, lb) + 0.05);
  }

  Color operator [](String role) => _colors[role]!;

  /// `{role: '#AARRGGBB'}`, the shape [parse] and the local cache read back.
  /// This palette with [roles] painted over it (a named theme's fixed colours): every other role is the panel's.
  PanelPalette overlaid(Map<String, Color> roles) => PanelPalette._(Map.unmodifiable({..._colors, ...roles}));

  Map<String, String> toHex() => {
        for (final e in _colors.entries)
          e.key: '#${e.value.toARGB32().toRadixString(16).padLeft(8, '0')}',
      };

  Color get background => this['background'];
  Color get backgroundAlt => this['background_alt'];
  Color get backgroundEnd => this['background_end'];
  Color get card => this['card'];
  Color get surfaceAlt => this['surface_alt'];
  Color get field => this['field'];
  Color get border => this['border'];
  Color get borderStrong => this['border_strong'];
  Color get text => this['text'];
  Color get textSecondary => this['text_secondary'];
  Color get icon => this['icon'];
  Color get onPrimary => this['on_primary'];
  /// The ink on a picture under the scrim. The panel's `on_dark` can be a brand colour (a blue that is 2.06:1 on the scrim over a white picture),
  /// so it is held to 4.5:1 over the scrim at the 70% the kit draws it, on the whitest picture; one that already reads is kept as given.
  Color get onDark => ColorManager.readableInk(
        this['on_dark'],
        [Color.alphaBlend(this['scrim'].withValues(alpha: 0.7), ColorMath.white), Color.alphaBlend(this['scrim'].withValues(alpha: 0.7), ColorMath.black)],
      );
  Color get primary => this['primary'];
  Color get secondary => this['secondary'];
  Color get tertiary => this['tertiary'];
  Color get header => this['header'];
  Color get headerBand => this['header_band'];
  Color get onHeader => this['on_header'];
  Color get navBackground => this['nav_background'];
  Color get navActive => this['nav_active'];
  Color get navInactive => this['nav_inactive'];
  Color get danger => this['danger'];
  Color get dangerInk => this['danger_ink'];
  Color get success => this['success'];
  Color get successInk => this['success_ink'];
  Color get warning => this['warning'];
  Color get info => this['info'];
  Color get messageReadTick => this['message_read_tick'];
  Color get alertStrip => this['alert_strip'];
  Color get checkbox => this['checkbox'];
  Color get checkboxCheck => this['checkbox_check'];
  Color get gold => this['gold'];
  Color get goldDeep => this['gold_deep'];
  Color get signal => this['signal'];
  Color get amber => this['amber'];
  Color get amberDeep => this['amber_deep'];
  Color get orange => this['orange'];
  Color get orangeDeep => this['orange_deep'];
  Color get scrim => this['scrim'];
  Color get coverGlass => this['cover_glass'];
  Color get glow1 => this['glow_1'];
  Color get glow2 => this['glow_2'];
  Color get glow3 => this['glow_3'];
  Color get backdropTop => this['backdrop_top'];
  Color get backdropBottom => this['backdrop_bottom'];
  Color get avatarPlaceholder => this['avatar_placeholder'];
  Color get shimmerBase => this['shimmer_base'];
  Color get shimmerHighlight => this['shimmer_highlight'];
  Color get primaryEdge => this['primary_edge'];
  List<Color> get avatarInitials =>
      [for (final role in PanelRoles.avatarInitials) this[role]];
}

/// A role was read while no colours are in force. [DependencyInjectionService] tells it from a real fault: a feature that read a
/// role while registering is registered again once the colours are in, instead of stopping the start.
class PanelColorsNotLoaded extends StateError {
  PanelColorsNotLoaded()
      : super('Panel colors are not loaded: nothing paints with a role before AppBoot has them');
}

/// The colours in force: both looks, from the last panel answer kept on the phone, then from the answer of this session.
/// The app holds no colour of its own, so a phone with neither has none: [isLoaded] is false, and `AppBoot` keeps the
/// first screen back until the panel has answered. No colour lives anywhere else in the app.
abstract final class PanelColors {
  static PanelPalette? _light;
  static PanelPalette? _dark;
  static String _version = '';
  static bool _keptAnswerWasShort = false;

  static bool get isLoaded => _light != null && _dark != null;
  static String get version => _version;

  /// True from [restoreCached] bringing back an answer short of roles (an update added one) until [persist] keeps the colours in
  /// force whole: the roles it lacked hold the colour of their nearest role, not the panel's. `AppBoot` asks the panel once, in the
  /// background, and the panel's answer is what replaces the kept one.
  static bool get keptAnswerWasShort => _keptAnswerWasShort;

  static PanelPalette of(Brightness? mode) {
    final palette = mode == Brightness.light ? _light : _dark;
    if (palette == null) {
      throw PanelColorsNotLoaded();
    }
    final fixed = _fixedPalette;
    if (fixed == null) return palette;
    final look = mode == Brightness.light ? Brightness.light : Brightness.dark;
    final cached = _themed[look];
    if (cached != null && identical(cached.base, palette) && identical(cached.fixed, fixed)) return cached.out;
    themedBuilds++;
    final painted = palette.overlaid(fixed.rolesOf(look) ?? themeRoles(fixed.of(look)));
    // the panel computed the ink of a danger or a success on ITS surfaces: on the theme's they are held readable again (the nearest the panel's own colour that reads)
    final grounds = [painted.card, painted.background, painted.surfaceAlt];
    final out = painted.overlaid({
      for (final role in const ['danger_ink', 'success_ink']) role: ColorManager.readableInk(palette[role], grounds),
    });
    _themed[look] = (base: palette, fixed: fixed, out: out);
    return out;
  }

  /// The fixed colours of the named theme chosen now (the default theme has none: the panel's colours are its own). Read once per change of the choice, not on every role read.
  static ThemePalette? get _fixedPalette {
    if (!_listensToLooks) {
      _listensToLooks = true;
      Look.changes.addListener(() => _fixedKnown = false);
    }
    if (!_fixedKnown) {
      _fixed = Look.of<ThemePalette>(themesPalettePoint);
      _fixedKnown = true;
    }
    return _fixed;
  }

  /// True while a named theme with colours of its own is chosen.
  static bool get fixedThemeActive => _fixedPalette != null;

  static bool _listensToLooks = false;
  static bool _fixedKnown = false;
  static ThemePalette? _fixed;
  static final Map<Brightness, ({PanelPalette base, ThemePalette fixed, PanelPalette out})> _themed = {};

  /// How many times a themed palette was worked out (once per look per change of the panel's answer or of the theme, not once per role read).
  @visibleForTesting
  static int themedBuilds = 0;

  /// Forgets which theme is chosen (a test that registers palettes after choosing).
  @visibleForTesting
  static void forgetTheme() {
    _fixedKnown = false;
    _themed.clear();
  }

  /// Applies a `palette` block (`{version, light, dark}`) over what is in force. A value that is missing or wrong in
  /// it keeps the value already in force, so a half-filled answer never leaves a role without a colour. With nothing in force
  /// yet, a role the block lacks is filled from the nearest role of the same block (`PanelRoles.nearest`), with one note in
  /// the log ([noteTo]): an answer that carries colours always opens the app. Only a block with no surface or no text colour in
  /// either look applies nothing, since it has nothing legible to fill the rest from. [kept] is the answer the phone kept (see
  /// [restoreCached]): completed the same way, but with no note (an update added the role; the panel is not at fault) and with
  /// [keptAnswerWasShort] raised so the boot asks the panel for the real value.
  /// Returns true when something changed.
  static bool install(Object? json, {bool kept = false}) {
    if (json is! Map) return false;
    final looks = PanelPalette.parseLooks(json['light'], json['dark'], baseLight: _light, baseDark: _dark);
    if (looks == null) return false;
    final version = '${json['version'] ?? ''}';
    final changed = _light == null ||
        _dark == null ||
        !mapEquals(_light!.toHex(), looks.light.toHex()) ||
        !mapEquals(_dark!.toHex(), looks.dark.toHex());
    _light = looks.light;
    _dark = looks.dark;
    _version = version;
    if (!kept) {
      _noteFilled(looks.filled);
    } else if (looks.filled.isNotEmpty) {
      _keptAnswerWasShort = true;
    }
    if (changed) ConstantsManager.colorsNotifier.value++;
    return changed;
  }

  /// Where the note about roles filled from the table goes: the log, and the crash reports as a non-fatal. A test replaces it.
  @visibleForTesting
  static void Function(String note) noteTo = (note) =>
      Methods.recordNonFatal(StateError(note), StackTrace.current, reason: 'the panel colours answer lacked roles');

  /// The one note about the roles an answer lacked. A role is only ever filled while nothing is in force (what is in force keeps
  /// its value, and the next start reads the full answer back), so the note comes once, not once per answer.
  static void _noteFilled(List<String> filled) {
    if (filled.isEmpty) return;
    String of(String look) {
      final roles = [for (final role in filled) if (role.startsWith('$look.')) role.substring(look.length + 1)];
      return roles.length == PanelRoles.all.length ? 'all ${roles.length} roles' : roles.join(', ');
    }

    final looks = [for (final look in const ['light', 'dark']) if (of(look).isNotEmpty) '$look: ${of(look)}'];
    noteTo('The panel colours answer lacks ${filled.length} role(s) (${looks.join('; ')}). Each was filled from the nearest role '
        'of the same answer (PanelRoles.nearest); send every role of the contract to remove this note.');
  }

  /// The last panel answer kept on the phone, applied on a cold start before the answer of this session arrives.
  /// A cache that lacks a role the app now knows (an update added one) is completed from its nearest roles and opens the app at
  /// once, even with no network; [keptAnswerWasShort] then makes the boot ask the panel in the background for the real value.
  /// A cache that is damaged, or has no surface or no text colour, applies nothing: [isLoaded] stays false, the boot asks the
  /// panel behind its screen, and the answer replaces the cache.
  static void restoreCached() {
    final cached = HiveManager().getData<String>(KeysManager.USER_BOX, KeysManager.PANEL_PALETTE_KEY);
    if (cached == null || cached.isEmpty) return;
    try {
      install(jsonDecode(cached), kept: true);
    } catch (swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, 'PanelColors.restoreCached');
      // Not a palette: nothing is applied (above).
    }
  }

  /// True when the phone holds a panel answer from an earlier session.
  static bool get hasCachedAnswer =>
      (HiveManager().getData<String>(KeysManager.USER_BOX, KeysManager.PANEL_PALETTE_KEY) ?? '').isNotEmpty;

  /// Takes the `palette` of a colours answer and keeps it on the phone: when it changed what is in force, when the phone holds no
  /// answer yet, or when the one it holds is short of roles ([keptAnswerWasShort]; even if the panel sends exactly what was filled
  /// in, the phone must hold a whole answer, or every start would ask again).
  static Future<void> apply(Object? palette) async {
    final changed = install(palette);
    if (changed || (palette is Map && (!hasCachedAnswer || _keptAnswerWasShort))) await persist();
  }

  /// Keeps the colours in force on the phone, whole: the next start reads them back and finds nothing short.
  static Future<void> persist() async {
    if (!isLoaded) return;
    await HiveManager().saveData(
      KeysManager.USER_BOX,
      KeysManager.PANEL_PALETTE_KEY,
      jsonEncode({'version': _version, 'light': _light!.toHex(), 'dark': _dark!.toHex()}),
    );
    _keptAnswerWasShort = false;
  }

  /// Test seam: forget what is in force.
  static void resetForTest() {
    _light = null;
    _dark = null;
    _version = '';
    _keptAnswerWasShort = false;
  }
}
