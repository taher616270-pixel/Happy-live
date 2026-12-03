import 'package:flutter/widgets.dart';
import 'package:pag/pag.dart' as lib;

import 'pag_feature.dart';
import 'pag_source.dart';

/// The one PAG widget of the app.
///
/// It draws [fallback] (or nothing) instead of the animation when
/// `features.pag` is off, when there is no usable [source], or when the native
/// decoder reports it cannot play the file - and each of those writes one log
/// line saying which, so a broken upload is never a silent blank.
class PagView extends StatefulWidget {
  const PagView({
    super.key,
    required this.source,
    this.width,
    this.height,
    this.loop = true,
    this.fallback,
    this.onError,
  });

  final PagSource? source;
  final double? width;
  final double? height;
  final bool loop;

  /// Drawn in place of the animation when it cannot be played.
  final Widget? fallback;

  /// Told once when the file could not be played.
  final VoidCallback? onError;

  @override
  State<PagView> createState() => _PagViewState();
}

class _PagViewState extends State<PagView> {
  bool _failed = false;
  bool _logged = false;

  String _describe(PagSource src) => switch (src) {
        PagBytesSource(:final bytes) => 'bytes(${bytes.length})',
        PagAssetSource(:final name) => 'asset($name)',
        PagNetworkSource(:final url) => url,
      };

  void _log(String why) {
    if (_logged) return;
    _logged = true;
    PagFeature.logger('PAG: $why; showing the fallback');
  }

  void _playFailed(Object error) {
    final src = widget.source;
    _log('cannot play ${src == null ? '' : _describe(src)} ($error)');
    widget.onError?.call();
    if (mounted) setState(() => _failed = true);
  }

  @override
  void didUpdateWidget(PagView old) {
    super.didUpdateWidget(old);
    final a = old.source, b = widget.source;
    final changed = a.runtimeType != b.runtimeType ||
        (a is PagNetworkSource && b is PagNetworkSource && a.url != b.url) ||
        (a is PagAssetSource && b is PagAssetSource && a.name != b.name);
    if (changed) {
      _failed = false;
      _logged = false;
    }
  }

  @override
  Widget build(BuildContext context) {
    final src = widget.source;
    final empty = widget.fallback ?? const SizedBox.shrink();
    if (!PagFeature.enabled) {
      _log('features.pag is off');
      return empty;
    }
    if (src == null) {
      _log('no usable source (empty, not https, or not a PAG file)');
      return empty;
    }
    if (_failed) return empty;

    final repeat = widget.loop
        ? lib.PAGView.REPEAT_COUNT_LOOP
        : lib.PAGView.REPEAT_COUNT_DEFAULT;
    return switch (src) {
      PagBytesSource(:final bytes) => lib.PAGView.bytes(bytes,
          width: widget.width,
          height: widget.height,
          repeatCount: repeat,
          autoPlay: true,
          onError: _playFailed),
      PagAssetSource(:final name, :final package) => lib.PAGView.asset(name,
          package: package,
          width: widget.width,
          height: widget.height,
          repeatCount: repeat,
          autoPlay: true,
          onError: _playFailed),
      PagNetworkSource(:final url) => lib.PAGView.network(url,
          width: widget.width,
          height: widget.height,
          repeatCount: repeat,
          autoPlay: true,
          onError: _playFailed),
    };
  }
}
