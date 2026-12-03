import 'package:general/src/features/animated_media/entro_signal.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/animated_media/pag/pag_feature.dart';
import 'package:general/src/features/room/engine/entrance_banner_view.dart';

export 'package:general/src/features/room/engine/entrance_banner_view.dart';

/// The room's entrance (wabble) banner. Drawing is [EntranceBannerView]'s,
/// shared with the store and bag previews; this only resolves the payload
/// (no wabble means no banner) and slides the non-SVGA kinds in.
class ShowEntroWidget extends StatefulWidget {
  final Map<String, dynamic> userIntroData;
  final dynamic offsetAnimationEntro;

  const ShowEntroWidget({
    super.key,
    required this.userIntroData,
    this.offsetAnimationEntro,
  });

  @override
  State<ShowEntroWidget> createState() => _ShowEntroWidgetState();
}

class _ShowEntroWidgetState extends State<ShowEntroWidget>
    with SingleTickerProviderStateMixin {
  late final AnimationController _slideController;
  late final Animation<Offset> _slide;
  bool _noBanner = false;

  @override
  void initState() {
    super.initState();
    _slideController = AnimationController(
      duration: const Duration(seconds: 5),
      vsync: this,
    );
    _slide = Tween(
      begin: const Offset(1, 0.0),
      end: const Offset(-1, 0.0),
    ).animate(
      CurvedAnimation(parent: _slideController, curve: Curves.easeInOut),
    );
    _validateUserIntroData();
  }

  void _validateUserIntroData() {
    final String? image = widget.userIntroData['wappelImage'];
    final pagOn = PagFeature.enabled;
    final kind = entranceAssetKind(image, pagEnabled: pagOn);
    final typeName = entranceTypeName(kind);
    final isTypeMatch = typeName != null;
    if (isTypeMatch) {
      widget.userIntroData['wappelType'] = typeName;
    } else if (image != null && image.isNotEmpty) {
      Methods.printLog(entranceUnsupportedMessage(image, pagEnabled: pagOn));
    }

    if (!isTypeMatch || image == null || image.isEmpty) {
      // No wabble (or one nothing can play): no banner at all. The chat line
      // «X entered the room» already says it; a stand-in bar is worse (app#201).
      _noBanner = true;
      WidgetsBinding.instance.addPostFrameCallback((_) => _svgaFinished());
      return;
    }

    if (widget.userIntroData['wappelType'] != 'svga') {
      _slideController.forward().whenComplete(() {
        EntroSignal.showEntro.value = null;
      });
    }
  }

  void _svgaFinished() {
    EntroSignal.showEntro.value = null;
  }

  @override
  void dispose() {
    _slideController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    Methods.printLog('🔁 ShowEntroWidget is called ${widget.userIntroData}');
    if (_noBanner) return const SizedBox.shrink();
    final data = widget.userIntroData;
    final banner = EntranceBannerView(
      url: data['wappelImage'] ?? '',
      name: (data['user_name_intro'] ?? '').toString(),
      avatarUrl: data['user_image_intro'],
      keyMap: data['wappelKeyName'],
      onFinished: _svgaFinished,
    );
    return data['wappelType'] == 'svga'
        ? banner
        : SlideTransition(position: _slide, child: banner);
  }
}
