import 'package:general/src/core/base/look.dart';
import 'package:general/src/features/banners/presentation/carousel/carousel_style.dart';
import 'package:general/src/features/banners/presentation/carousel/dead_images.dart';
import 'package:general/src/features/banners/banners_strings.dart';
import 'package:general/src/features/banners/domain/entities/carousel_entity.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/banners/presentation/carousel/bloc/get_carousel_bloc.dart';
import 'package:general/src/features/banners/presentation/carousel/widgets/carousel_page_view.dart';

/// The strip of banners a page draws on top of its list: [place] is the name the page gave its strip (the server announces the same name
/// for the feature that owns the page). It asks for its banners when it is first drawn and draws nothing while there are none.
class BannerStrip extends StatefulWidget {
  final String place;

  /// Height override in logical pixels, for a skin whose banner is a different size from the shared one. Null keeps the shared height.
  final double? height;

  const BannerStrip({
    super.key,
    required this.place,
    this.height,
  });

  @override
  State<BannerStrip> createState() => _BannerStripState();
}

class _BannerStripState extends State<BannerStrip> {
  late final String _noEventsTitle;
  late final String _noEventsSubtitle;

  final DeadImages _dead = DeadImages();

  void _imageFailed(int id) {
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted && _dead.add(id)) setState(() {});
    });
  }

  @override
  void initState() {
    super.initState();
    _noEventsTitle = BannersStrings.noEventsNow.tr();
    _noEventsSubtitle = BannersStrings.noEventsNowMsg.tr();
    final bloc = di<GetCarouselBloc>();
    if (!bloc.state.strip(widget.place).state.isLoaded) {
      bloc.add(GetStripEvent(widget.place));
    }
  }

  @override
  Widget build(BuildContext context) => LookBuilder<CarouselStyle>(
        point: CarouselStyle.point,
        builder: (context, look) => _strip(context, (look ?? CarouselStyle.base).height.h),
      );

  Widget _strip(BuildContext context, double defaultHeight) {
    return BlocBuilder<GetCarouselBloc, GetCarouselState>(
      bloc: di<GetCarouselBloc>(),
      buildWhen: (previous, current) =>
          previous.strip(widget.place) != current.strip(widget.place),
      builder: (context, state) {
        final strip = state.strip(widget.place);
        final List<CarouselEntity> list = _dead.alive(strip.items);
        final hasData = list.isNotEmpty;

        if (!hasData && !strip.state.isLoading) return const SizedBox.shrink();

        // the margins are the strip's own, from the kit: every page that draws it gets the same ones (xs above: the header over it already leaves about 9, so the gap seen is about 13)
        return Padding(
          padding: EdgeInsets.only(top: AppSpace.xs.h, left: AppSpace.lg.w, right: AppSpace.lg.w),
          child: SizedBox(
          height: widget.height ?? defaultHeight,
          child: AppAsyncView(
            reqState: strip.state,
            title: _noEventsTitle,
            subTitle: _noEventsSubtitle,
            childEmpty: const SizedBox.shrink(),
            child: hasData
                ? CarouselPageView(
                    sliders: list,
                    place: widget.place,
                    height: widget.height,
                    width: ScreenUtil().screenWidth - 2 * AppSpace.lg.w,
                    onImageFailed: _imageFailed,
                  )
                : const SizedBox.shrink(),
          ),
          ),
        );
      },
    );
  }
}
