import 'package:general/src/features/room/interactions/room_interactions_assets.dart';
import 'dart:async';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/interactions/results/result_art.dart';
import 'package:general/src/features/animated_media/widgets/cache_svga_widget.dart';

class DiceResultBody extends StatefulWidget {
  final int randomNum;

  const DiceResultBody({
    super.key,
    required this.randomNum,
  });

  static void clearCache() => _DiceResultBodyState._diceFaceShown.clear();

  @override
  State<DiceResultBody> createState() => _DiceResultBodyState();
}

class _DiceResultBodyState extends State<DiceResultBody>
    with AutomaticKeepAliveClientMixin {
  static final Map<String, bool> _diceFaceShown = {};

  Timer? _timer;
  String? _art;

  bool get _isShowFinalFace => _diceFaceShown[widget.key.toString()] ?? false;

  set _isShowFinalFace(bool value) {
    _diceFaceShown[widget.key.toString()] = value;
  }

  final List<String> dicNum = [
    RoomInteractionsAssets.dic1,
    RoomInteractionsAssets.dic2,
    RoomInteractionsAssets.dic3,
    RoomInteractionsAssets.dic4,
    RoomInteractionsAssets.dic5,
    RoomInteractionsAssets.dic6,
  ];

  @override
  void initState() {
    super.initState();

    _art = freeGameArt('dice');

    if (!_isShowFinalFace) {
      _timer = Timer(const Duration(milliseconds: 1500), () {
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
    _diceFaceShown.remove(widget.key.toString());
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    super.build(context);

    final art = _art;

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
                  : img.contains(".svg")
                      ? SvgPicture.network(
                          EndPoints.getImage(img),
                          placeholderBuilder: (context) => const SizedBox(),
                          errorBuilder: (context, error, stackTrace) =>
                              const SizedBox(),
                          fit: BoxFit.contain,
                        )
                      : ImageViewWidget(
                          url: EndPoints.getImage(img),
                          boxFit: BoxFit.contain,
                        ),
            )
          : Image.asset(
              dicNum[widget.randomNum],
              width: 35.w,
              height: 35.h,
            ),
    );

    /* return ValueListenableBuilder<bool>(
      valueListenable: isInPip,
      builder: (context, pipValue, _) {
        if (pipValue && !_isShowFinalFace) {
          return Image.asset(
            widget.image,
            width: 25.w,
            height: 25.h,
          );
        }

        return _isShowFinalFace
            ? Image.asset(
                widget.image,
                width: 25.w,
                height: 25.h,
              )
            : SizedBox(
                width: 40.w,
                height: 40.h,
                child: (img.contains(".svga") ||
                        img.contains(".zz") ||
                        img.contains(".zzz"))
                    ? CacheSVGAWidget(
                        svgaUrl: img,
                        fit: BoxFit.contain,
                        typesCache: TypesCache.other,
                      )
                    : img.contains(".svg")
                        ? SvgPicture.network(
                            EndPoints.getImage(img),
                            placeholderBuilder: (context) => const SizedBox(),
                            height: 100,
                            fit: BoxFit.contain,
                          )
                        : ImageViewWidget(
                            url: EndPoints.getImage(img),
                            boxFit: BoxFit.contain,
                          ),
              );
      },
    );
   */
  }

  @override
  bool get wantKeepAlive => true;
}
