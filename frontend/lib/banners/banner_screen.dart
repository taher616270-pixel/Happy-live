import 'dart:async';
import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;
import 'package:video_player/video_player.dart';

import '../widgets/happy_network_image.dart';

/// Banners & Splash 2.2.13 — بنر الفتح (Splash): شاشة كاملة بعد
/// الدخول، صورة أو فيديو، تُعرض مرة لكل مستخدم حتى تُستنفد كلها
/// (GET /banners يتذكّر من رأى ماذا). زر «تخطى» بعدّاد تنازلي 5
/// كما في ملف الحزمة، وعند انتهائه أو التخطي أو فشل الصورة يكمّل
/// للرئيسية. لا بنر = لا شاشة.
class BannerSplash {
  const BannerSplash({required this.imageUrl, this.redirectUrl = ''});

  final String imageUrl;
  final String redirectUrl;

  bool get isVideo {
    final path = Uri.tryParse(imageUrl)?.path.toLowerCase() ?? '';
    return path.endsWith('.mp4') || path.endsWith('.webm') || path.endsWith('.mov');
  }

  /// prepare() of the opening screen: fetch the next splash; the
  /// splash waits only briefly and never blocks entering the app.
  static Future<BannerSplash?> fetch({
    required String apiBase,
    required String accessToken,
  }) async {
    try {
      final response = await http.get(
        Uri.parse('$apiBase/banners'),
        headers: {'Authorization': 'Bearer $accessToken'},
      ).timeout(const Duration(seconds: 4));
      if (response.statusCode != 200) return null;
      final decoded = jsonDecode(response.body);
      if (decoded is! Map) return null;
      final data = decoded['data'] ?? decoded['banner'];
      if (data is! Map) return null;
      final imageUrl = '${data['image_url'] ?? ''}'.trim();
      if (imageUrl.isEmpty) return null;
      return BannerSplash(
        imageUrl: imageUrl,
        redirectUrl: '${data['redirect_url'] ?? ''}'.trim(),
      );
    } catch (_) {
      return null;
    }
  }
}

class BannerScreen extends StatefulWidget {
  const BannerScreen({super.key, required this.banner});

  final BannerSplash banner;

  @override
  State<BannerScreen> createState() => _BannerScreenState();
}

class _BannerScreenState extends State<BannerScreen> {
  int _countdown = 5;
  Timer? _timer;
  VideoPlayerController? _video;
  bool _done = false;

  @override
  void initState() {
    super.initState();
    _timer = Timer.periodic(const Duration(seconds: 1), (timer) {
      if (!mounted) return;
      if (_countdown == 0) {
        _finish();
      } else {
        setState(() => _countdown--);
      }
    });
    if (widget.banner.isVideo) {
      final controller = VideoPlayerController.networkUrl(
        Uri.parse(widget.banner.imageUrl),
      );
      _video = controller;
      controller.initialize().then((_) {
        if (!mounted) return;
        controller
          ..setLooping(true)
          ..setVolume(0)
          ..play();
        setState(() {});
      }).catchError((_) => _finish());
    }
  }

  void _finish() {
    if (_done) return;
    _done = true;
    _timer?.cancel();
    _timer = null;
    if (mounted) Navigator.of(context).pop();
  }

  @override
  void dispose() {
    _timer?.cancel();
    _video?.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final size = MediaQuery.sizeOf(context);
    final video = _video;
    return Material(
      color: Colors.black,
      child: Stack(
        alignment: AlignmentDirectional.center,
        children: [
          SizedBox(
            width: size.width,
            height: size.height,
            child: widget.banner.isVideo
                ? (video != null && video.value.isInitialized
                    ? FittedBox(
                        fit: BoxFit.cover,
                        clipBehavior: Clip.hardEdge,
                        child: SizedBox(
                          width: video.value.size.width,
                          height: video.value.size.height,
                          child: VideoPlayer(video),
                        ),
                      )
                    : const SizedBox.shrink())
                : HappyNetworkImage(
                    widget.banner.imageUrl,
                    width: size.width,
                    height: size.height,
                    fit: BoxFit.cover,
                    errorBuilder: (_, __, ___) {
                      WidgetsBinding.instance
                          .addPostFrameCallback((_) => _finish());
                      return const SizedBox.shrink();
                    },
                  ),
          ),
          SafeArea(
            child: Align(
              alignment: AlignmentDirectional.topEnd,
              child: Padding(
                padding: const EdgeInsetsDirectional.all(16),
                child: FilledButton.tonal(
                  onPressed: _finish,
                  child: Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Text('$_countdown'),
                      const SizedBox(width: 6),
                      const Text('تخطى'),
                    ],
                  ),
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}
