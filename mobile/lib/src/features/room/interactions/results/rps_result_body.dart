import 'package:general/src/features/room/interactions/room_interactions_assets.dart';
import 'dart:async';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/interactions/results/result_art.dart';
import 'package:general/src/features/animated_media/widgets/cache_svga_widget.dart';

class RockPaperScissorsResultBody extends StatefulWidget {
  const RockPaperScissorsResultBody({super.key, required this.randomNum});
  final int randomNum;

  @override
  State<RockPaperScissorsResultBody> createState() =>
      _RockPaperScissorsResultBodyState();
}

class _RockPaperScissorsResultBodyState extends State<RockPaperScissorsResultBody>
    with AutomaticKeepAliveClientMixin {
  static final Map<String, bool> _rpsFaceShown = {};

  Timer? _timer;

  bool get _isShowFinalFace => _rpsFaceShown[widget.key.toString()] ?? false;

  set _isShowFinalFace(bool value) {
    _rpsFaceShown[widget.key.toString()] = value;
  }

  final List<String> brickPaperNum = [
    RoomInteractionsAssets.brick,
    RoomInteractionsAssets.paper,
    RoomInteractionsAssets.scissors,
  ];

  @override
  void initState() {
    super.initState();
    if (!_isShowFinalFace) {
      _timer = Timer(const Duration(seconds: 3), () {
        if (mounted) {
          setState(() {
            _isShowFinalFace = true;
          });
        }
      });
    }
  }

  @override
  void dispose() {
    _timer?.cancel();
    // _rpsFaceShown.remove(widget.key.toString());
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    super.build(context);

    final art = freeGameArt('rps');

    if (art == null) {
      return const AppLoading();
    }

    final String img = art;

    return Center(
      child: !_isShowFinalFace
          ? SizedBox(
              width: 35.w,
              height: 35.h,
              child: isShippedArt(img)
                  ? Image.asset(img, fit: BoxFit.contain)
                  : (img.contains(".svga") ||
                      img.contains(".zz") ||
                      img.contains(".zzz"))
                  ? CacheSvgaWidget(
                      url: img,
                      boxFit: BoxFit.contain,
                    )
                  : ImageViewWidget(
                      url: img,
                      boxFit: BoxFit.contain,
                    ),
            )
          : Image.asset(
              brickPaperNum[widget.randomNum],
              width: 35.w,
              height: 35.h,
            ),
    );
  }

  @override
  bool get wantKeepAlive => true;
}
