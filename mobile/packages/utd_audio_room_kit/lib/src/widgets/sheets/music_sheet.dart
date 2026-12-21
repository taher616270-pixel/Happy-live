import 'package:flutter/material.dart';
import 'package:utd_media_client/utd_media_client.dart';

import '../../controller/music_controller.dart';
import '../../theme/utd_room_scope.dart';
import '../../theme/utd_room_strings.dart';
import '../../theme/utd_room_theme.dart';
import 'utd_sheet.dart';

/// The host's music player sheet: pick a song, play or pause, stop, the volume on this phone and in the room, and whether the song is sent to
/// everyone in the room. The colors are the room theme's, every direction is directional.
class UTDMusicSheet extends StatelessWidget {
  const UTDMusicSheet({super.key, required this.music, required this.pickFile});

  final UTDMusicController music;

  /// The app's file chooser (`UTDAudioRoomConfig.musicFilePicker`).
  final Future<String?> Function() pickFile;

  /// Opens the sheet: the app's own (`UTDAudioRoomConfig.musicSheetBuilder`) when it gave one, the kit's otherwise.
  static Future<void> show(BuildContext context, {required UTDMusicController music, required Future<String?> Function() pickFile}) {
    final custom = UTDRoomScope.maybeOf(context)?.musicSheetBuilder;
    return showUTDRoomSheet<void>(context, builder: (sheetContext) => custom != null ? custom(sheetContext, music) : UTDMusicSheet(music: music, pickFile: pickFile));
  }

  static String _clock(int ms) {
    final total = ms < 0 ? 0 : ms ~/ 1000;
    final m = total ~/ 60;
    final s = total % 60;
    return '$m:${s.toString().padLeft(2, '0')}';
  }

  @override
  Widget build(BuildContext context) {
    final scope = UTDRoomScope.of(context);
    final t = scope.theme;
    final s = scope.strings;

    Future<void> pick() async {
      try {
        await music.pick(pickFile);
      } on UtdmMusicUnavailableException {
        // the player does not exist here: the sheet is not offered there, nothing to show
      }
    }

    Widget circle({required double size, required Color fill, required IconData icon, required Color ink, required double iconSize, required String label, required VoidCallback? onTap, Key? key}) {
      return Semantics(
        button: true,
        label: label,
        child: Tooltip(
          message: label,
          child: InkResponse(
            key: key,
            onTap: onTap,
            radius: size / 2 + 4,
            child: Container(
              width: size,
              height: size,
              decoration: BoxDecoration(shape: BoxShape.circle, color: fill),
              child: Icon(icon, size: iconSize, color: ink),
            ),
          ),
        ),
      );
    }

    return Padding(
      padding: const EdgeInsets.all(16),
      child: ValueListenableBuilder<UtdmMusicStatus>(
        valueListenable: music.status,
        builder: (context, st, _) {
          final hasFile = st.hasMedia || st.state == UtdmMusicState.loading;
          final children = <Widget>[
            Text(s.musicTitle, style: TextStyle(color: t.onSurface, fontSize: 16, fontWeight: FontWeight.w700)),
            const SizedBox(height: 16),
          ];
          if (!hasFile) {
            children.addAll([
              Center(
                child: Container(
                  width: 64,
                  height: 64,
                  decoration: BoxDecoration(shape: BoxShape.circle, color: t.iconButtonBackground),
                  child: Icon(Icons.queue_music_rounded, size: 28, color: t.onSurface),
                ),
              ),
              const SizedBox(height: 12),
              Center(child: Text(s.musicPickHint, style: TextStyle(color: t.onSurfaceMuted, fontSize: 13))),
              const SizedBox(height: 16),
              SizedBox(
                height: 48,
                child: FilledButton(
                  key: const ValueKey('music-pick'),
                  onPressed: pick,
                  style: FilledButton.styleFrom(backgroundColor: t.primary, foregroundColor: t.onPrimary, shape: const StadiumBorder()),
                  child: Text(s.pickMusicFile),
                ),
              ),
            ]);
            if (st.state == UtdmMusicState.error && st.error != UtdmMusicError.none) {
              children.addAll([const SizedBox(height: 8), Center(child: Text(_errorText(s, st.error), style: TextStyle(color: t.dangerOnSurface, fontSize: 12)))]);
            }
          } else {
            final playing = st.state == UtdmMusicState.playing;
            final duration = st.durationMs <= 0 ? 1 : st.durationMs;
            final position = st.positionMs.clamp(0, duration);
            children.addAll([
              // the song
              Row(
                children: [
                  Container(
                    width: 48,
                    height: 48,
                    decoration: BoxDecoration(borderRadius: BorderRadius.circular(12), color: t.iconButtonBackground),
                    child: Icon(Icons.music_note_rounded, size: 24, color: t.onSurface),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: ValueListenableBuilder<String?>(
                      valueListenable: music.fileName,
                      builder: (_, name, __) => Text(name ?? '', maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(color: t.onSurface, fontSize: 14, fontWeight: FontWeight.w600)),
                    ),
                  ),
                  TextButton(
                    key: const ValueKey('music-change'),
                    onPressed: pick,
                    style: TextButton.styleFrom(minimumSize: const Size(48, 48), foregroundColor: t.bubbleSenderColor),
                    child: Text(s.changeMusicFile, style: const TextStyle(fontSize: 13)),
                  ),
                ],
              ),
              const SizedBox(height: 16),
              // the progress
              SliderTheme(
                data: SliderTheme.of(context).copyWith(
                  trackHeight: 4,
                  activeTrackColor: t.primary,
                  inactiveTrackColor: t.outline,
                  thumbColor: t.primary,
                  thumbShape: const RoundSliderThumbShape(enabledThumbRadius: 7),
                ),
                child: SizedBox(
                  height: 48,
                  child: Slider(
                    key: const ValueKey('music-progress'),
                    value: position.toDouble(),
                    min: 0,
                    max: duration.toDouble(),
                    onChanged: st.durationMs <= 0 ? null : (v) => music.seekTo(v.round()),
                  ),
                ),
              ),
              Directionality(
                textDirection: TextDirection.ltr,
                child: Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    Text(_clock(st.positionMs), style: TextStyle(color: t.onSurfaceMuted, fontSize: 11)),
                    Text(_clock(st.durationMs), style: TextStyle(color: t.onSurfaceMuted, fontSize: 11)),
                  ],
                ),
              ),
              const SizedBox(height: 16),
              // play / pause, stop
              Row(
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  circle(
                    key: const ValueKey('music-play'),
                    size: 56,
                    fill: t.primary,
                    icon: playing ? Icons.pause_rounded : Icons.play_arrow_rounded,
                    ink: t.onPrimary,
                    iconSize: 28,
                    label: playing ? s.musicPauseLabel : s.musicPlayLabel,
                    onTap: music.togglePlay,
                  ),
                  const SizedBox(width: 16),
                  circle(
                    key: const ValueKey('music-stop'),
                    size: 44,
                    fill: t.iconButtonBackground,
                    icon: Icons.stop_rounded,
                    ink: t.onSurface,
                    iconSize: 22,
                    label: s.musicStopLabel,
                    onTap: music.stop,
                  ),
                ],
              ),
              const SizedBox(height: 16),
              _volumeRow(t, music.localVolume, Icons.headphones_rounded, s.musicLocalVolume, music.setLocalVolume, const ValueKey('music-local-volume'), enabled: true),
              ValueListenableBuilder<bool>(
                valueListenable: music.sendToAll,
                builder: (_, on, __) => _volumeRow(t, music.roomVolume, Icons.campaign_rounded, s.musicRoomVolume, music.setRoomVolume, const ValueKey('music-room-volume'), enabled: on),
              ),
              const SizedBox(height: 8),
              SizedBox(
                height: 56,
                child: Row(
                  children: [
                    Expanded(
                      child: Column(
                        mainAxisAlignment: MainAxisAlignment.center,
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(s.musicSendToAll, style: TextStyle(color: t.onSurface, fontSize: 14)),
                          Text(s.musicSendToAllHint, style: TextStyle(color: t.onSurfaceMuted, fontSize: 12)),
                        ],
                      ),
                    ),
                    ValueListenableBuilder<bool>(
                      valueListenable: music.sendToAll,
                      builder: (_, on, __) => Switch(key: const ValueKey('music-send-to-all'), value: on, activeThumbColor: t.primary, onChanged: music.setSendToAll),
                    ),
                  ],
                ),
              ),
            ]);
          }
          return Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: children);
        },
      ),
    );
  }

  Widget _volumeRow(UTDRoomTheme t, ValueNotifier<double> volume, IconData icon, String label, Future<void> Function(double) onChanged, Key key, {required bool enabled}) {
    return Opacity(
      opacity: enabled ? 1 : 0.38,
      child: ValueListenableBuilder<double>(
        valueListenable: volume,
        builder: (_, v, __) => SizedBox(
          height: 48,
          child: Row(
            children: [
              Icon(icon, size: 20, color: t.onSurface),
              const SizedBox(width: 8),
              Text(label, style: TextStyle(color: t.onSurface, fontSize: 13)),
              Expanded(
                child: SliderTheme(
                  data: SliderThemeData(trackHeight: 4, activeTrackColor: t.primary, inactiveTrackColor: t.outline, thumbColor: t.primary),
                  child: Slider(key: key, value: v, onChanged: enabled ? (x) => onChanged(x) : null),
                ),
              ),
              SizedBox(
                width: 32,
                child: Directionality(
                  textDirection: TextDirection.ltr,
                  child: Text('${(v * 100).round()}', textAlign: TextAlign.end, style: TextStyle(color: t.onSurfaceMuted, fontSize: 12)),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  static String _errorText(UTDRoomStrings s, UtdmMusicError e) {
    switch (e) {
      case UtdmMusicError.unsupportedFormat:
        return s.musicErrorFormat;
      case UtdmMusicError.openFailed:
        return s.musicErrorOpen;
      case UtdmMusicError.engineNotBuilt:
        return s.musicErrorUnavailable;
      case UtdmMusicError.decoderFailed:
      case UtdmMusicError.none:
        return s.musicErrorDecoder;
    }
  }
}
