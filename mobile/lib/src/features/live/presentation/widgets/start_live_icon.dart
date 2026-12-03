import 'package:flutter/material.dart';
import 'package:flutter/services.dart' show rootBundle;
import 'package:flutter_svg/flutter_svg.dart';
import 'package:general/src/core/ui/app_tokens.dart';
import 'package:general/src/core/ui/color_manager.dart';
import 'package:general/src/features/live/live_assets.dart';

/// The Meow Live camera of the "start a live" button, on the broadcast page (owner 11-29: the camera is not on the voice rooms' home any more).
///
/// Two drawings of the same camera: the coloured one takes its three colours from the app's
/// tokens at run time (the accent, a deeper partner of it, the ink laid on the accent); the
/// single-colour one is painted in the header's own ink. The coloured one is for a dark header
/// (the ink handed in is light), the single-colour one for a light header.
class StartLiveIcon extends StatefulWidget {
  const StartLiveIcon({super.key, required this.ink, required this.size, this.monochrome = false, this.alwaysColored = false});

  /// The header's ink for its icons.
  final Color ink;
  final double size;

  /// Draws the single-colour camera in [ink] whatever [ink] is, for a header that picks the camera's colour itself (a brand colour that shows on its
  /// band). Without it the drawing follows the ink: the coloured one for a light ink, the single-colour one for a dark ink.
  final bool monochrome;

  /// Draws the coloured camera whatever [ink] is (the broadcast page's button on a light header: the owner wants the coloured one in every theme).
  final bool alwaysColored;

  /// Whether the camera is drawn in the coloured drawing for [ink].
  bool get _colored => !monochrome && (alwaysColored || onDarkHeader(ink));

  @override
  State<StartLiveIcon> createState() => _StartLiveIconState();

  // the drawing's own colours are read out of the file (its two gradient stops, in order, and the plain fills of the mark), so no colour is named in the code
  static final RegExp _stop = RegExp(r'stop-color="#[0-9A-Fa-f]{6}"');
  static final RegExp _markFill = RegExp(r'fill="#[0-9A-Fa-f]{6}"');

  static String? _coloredTemplate;
  static Future<String>? _coloredLoading;
  static String? _monoTemplate;
  static Future<String>? _monoLoading;

  /// Whether a header whose icon ink is [ink] is dark (the camera then is the coloured one).
  static bool onDarkHeader(Color ink) => ink.computeLuminance() > 0.5;

  static String _hex(Color c) => c.toARGB32().toRadixString(16).padLeft(8, '0').substring(2);

  /// [c] a quarter darker: the far end of the gradient when the panel gives no second colour.
  static Color deeper(Color c) {
    final hsl = HSLColor.fromColor(c);
    return hsl.withLightness((hsl.lightness * 0.75).clamp(0.0, 1.0)).toColor();
  }

  /// The coloured drawing in [accent], [accentEnd] and [mark]. The gradient id carries the colours,
  /// so two icons in different colours on one screen never share a gradient.
  static String colorize(String template, {required Color accent, required Color accentEnd, required Color mark}) {
    final start = _hex(accent);
    final end = _hex(accentEnd);
    var stop = 0;
    return template
        .replaceAll('id="g"', 'id="g$start$end"')
        .replaceAll('url(#g)', 'url(#g$start$end)')
        .replaceAllMapped(_stop, (_) => 'stop-color="#${stop++ == 0 ? start : end}"')
        .replaceAllMapped(_markFill, (_) => 'fill="#${_hex(mark)}"');
  }

  /// The coloured drawing in the app's colours as they stand now.
  static String appColored(String template) => colorize(
        template,
        accent: AppRole.accent,
        accentEnd: ColorManager.palette.accentSecondary ?? deeper(AppRole.accent),
        mark: AppRole.onAccent,
      );

  static Future<String> _load(bool colored) {
    if (colored) {
      return _coloredLoading ??= rootBundle.loadString(LiveAssets.startLive).then((s) => _coloredTemplate = s);
    }
    return _monoLoading ??= rootBundle.loadString(LiveAssets.startLiveMono).then((s) => _monoTemplate = s);
  }
}

class _StartLiveIconState extends State<StartLiveIcon> {
  @override
  void initState() {
    super.initState();
    _ensure();
  }

  @override
  void didUpdateWidget(StartLiveIcon old) {
    super.didUpdateWidget(old);
    _ensure();
  }

  void _ensure() {
    final colored = widget._colored;
    final loaded = colored ? StartLiveIcon._coloredTemplate : StartLiveIcon._monoTemplate;
    if (loaded == null) {
      StartLiveIcon._load(colored).then((_) {
        if (mounted) setState(() {});
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final colored = widget._colored;
    final template = colored ? StartLiveIcon._coloredTemplate : StartLiveIcon._monoTemplate;
    if (template == null) return SizedBox(width: widget.size, height: widget.size);
    if (colored) {
      return SvgPicture.string(
        StartLiveIcon.appColored(template),
        width: widget.size,
        height: widget.size,
      );
    }
    return SvgPicture.string(
      template,
      width: widget.size,
      height: widget.size,
      colorFilter: ColorFilter.mode(widget.ink, BlendMode.srcIn),
    );
  }
}
