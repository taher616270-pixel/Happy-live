import 'package:general/src/core/index.dart';

/// The one switch of the app. Off, on and disabled each stay readable: the off and disabled thumb is a
/// light circle (3:1 against the track) and every track has an outline, so a disabled switch is dimmer
/// but never blends into the card. The track that is on is [AppRole.accentEdge], 3:1 on the card and on the page
/// whatever brand colour the buyer picked (a yellow accent is 1.3:1 on a light page), and the thumb reads 3:1 on it.
class AppSwitch extends StatelessWidget {
  const AppSwitch({super.key, required this.value, required this.onChanged});

  final bool value;

  /// Null draws the disabled state.
  final ValueChanged<bool>? onChanged;

  @override
  Widget build(BuildContext context) {
    final enabled = onChanged != null;
    final onTrack = AppRole.accentEdge;
    final track = value
        ? (enabled ? onTrack : onTrack.withValues(alpha: 0.55))
        : AppRole.surfaceSunken;
    final onThumb = ColorManager.readableInk(AppRole.onAccent, [onTrack], minRatio: 3);
    final thumb = value
        ? onThumb
        : (enabled ? AppRole.textPrimary : AppRole.textSecondary);
    final outline = value ? AppRole.primaryEdge : AppRole.borderStrong;
    return Switch.adaptive(
      value: value,
      onChanged: onChanged,
      activeThumbColor: onThumb,
      activeTrackColor: track,
      inactiveThumbColor: thumb,
      inactiveTrackColor: track,
      thumbColor: WidgetStatePropertyAll(thumb),
      trackColor: WidgetStatePropertyAll(track),
      trackOutlineColor: WidgetStatePropertyAll(outline),
    );
  }
}
