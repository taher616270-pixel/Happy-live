import 'dart:io';

import 'package:flutter/foundation.dart';
import 'package:general/src/core/base/animated_asset_renderers.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/animated_media/pag/pag_source.dart';
import 'package:general/src/features/animated_media/pag/pag_view.dart';

/// Debug builds only (the route is not served in release). Plays one sample of each format through
/// AnimatedAsset.auto with a storage-relative path (sample.x; the storage base ends with a slash), exactly as the app gets a product's file:
///
///   python -m http.server 8789 --directory test/fixtures/animated_media
///   adb reverse tcp:8789 tcp:8789
///   (git-bash: MSYS_NO_PATHCONV=1 before flutter run)
///   flutter run --dart-define=API_BASE_URL=<test server> --dart-define=STORAGE_URL=http://127.0.0.1:8789 --dart-define=DEV_ROUTE=/dev/animated_media
///
/// (the debug manifest allows cleartext, the trusted-host rule needs the storage host to be that address).
class AnimatedMediaDevPage extends StatefulWidget {
  const AnimatedMediaDevPage({super.key});

  @override
  State<AnimatedMediaDevPage> createState() => _AnimatedMediaDevPageState();
}

class _Sample {
  const _Sample(this.label, this.file, {this.type});
  final String label;
  final String file;
  final String? type;
}

const _samples = [
  _Sample('svga', 'sample.svga'),
  _Sample('mp4', 'sample_mp4.mp4', type: 'mp4'),
  _Sample('alpha', 'sample_alpha.mp4', type: 'alpha'),
  _Sample('vap', 'sample_vap.mp4', type: 'vap'),
  _Sample('pag', 'sample.pag'),
  _Sample('lottie', 'sample.json'),
];

class _AnimatedMediaDevPageState extends State<AnimatedMediaDevPage> {
  final Map<String, String> _status = {};

  @override
  Widget build(BuildContext context) {
    if (!kDebugMode) return const SizedBox.shrink();
    return AppScaffold(
      title: 'animated_media samples', // i18n-ok: debug-only page
      body: ListView(
        padding: context.paddingAll(AppSpace.lg),
        children: [
          TextWidget('storage: ${EndPoints.storageURL}'), // i18n-ok: debug-only page
          TextWidget(
            'players installed: ${animatedAssetRenderers.visible().map((r) => r.id).join(', ')}', // i18n-ok: debug-only page
          ),
          for (final s in _samples)
            AppCard(
              margin: context.paddingOnly(top: AppSpace.md),
              padding: context.paddingAll(AppSpace.md),
              child: Row(
                children: [
                  ColoredBox(
                    // a dark ground: the svga sample is a faint white glow, invisible on the light page
                    color: AppRole.fixedDarkBg,
                    child: SizedBox(
                      width: 160.w,
                      height: 160.w,
                      child:
                          s.label == 'pag'
                              ? _PagFromBytes(
                                key: ValueKey('dev_${s.label}'),
                                url: '${EndPoints.storageURL}${s.file}',
                                size: 160.w,
                                onError:
                                    () => setState(
                                      () => _status[s.label] = 'ERROR',
                                    ),
                              )
                              : AnimatedAsset.auto(
                                key: ValueKey('dev_${s.label}'),
                                url: s.file,
                                type: s.type,
                                size: 160.w,
                                fit: BoxFit.contain,
                                onError:
                                    () => setState(
                                      () => _status[s.label] = 'ERROR',
                                    ),
                              ),
                    ),
                  ),
                  SizedBox(width: AppSpace.lg.w),
                  Expanded(
                    child: TextWidget(
                      '${s.label} | ${s.file} | ${_status[s.label] ?? 'no error reported (look at the box)'}', // i18n-ok: debug-only page
                    ),
                  ),
                ],
              ),
            ),
        ],
      ),
    );
  }
}

/// PAG is only fetched over https by design (PagSource), so the local http fixture is read here and handed over as bytes.
class _PagFromBytes extends StatefulWidget {
  const _PagFromBytes({
    super.key,
    required this.url,
    required this.size,
    required this.onError,
  });

  final String url;
  final double size;
  final VoidCallback onError;

  @override
  State<_PagFromBytes> createState() => _PagFromBytesState();
}

class _PagFromBytesState extends State<_PagFromBytes> {
  PagSource? _source;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final client = HttpClient();
      final res = await (await client.getUrl(Uri.parse(widget.url))).close();
      final bytes = await consolidateHttpClientResponseBytes(res);
      client.close();
      if (mounted) setState(() => _source = PagSource.resolve(bytes: bytes));
    } catch (_) {
      widget.onError();
    }
  }

  @override
  Widget build(BuildContext context) => PagView(
    source: _source,
    width: widget.size,
    height: widget.size,
    loop: true,
    onError: widget.onError,
  );
}
