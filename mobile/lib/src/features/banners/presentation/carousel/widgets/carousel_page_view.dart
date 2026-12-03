import 'package:general/src/core/base/look.dart';
import 'package:general/src/features/banners/presentation/carousel/carousel_style.dart';
import 'package:general/src/components/event_card/event_card.dart';
import 'package:general/src/features/banners/presentation/carousel/open_banner_link.dart';
import 'package:carousel_slider/carousel_slider.dart';
import 'package:general/src/features/banners/domain/entities/carousel_entity.dart';
import 'package:general/src/features/banners/presentation/carousel/bloc/get_carousel_bloc.dart';
import 'package:general/src/core/index.dart';

class CarouselPageView extends StatelessWidget {
  final List<CarouselEntity>? sliders;
  final String place;

  /// The width of one banner: the strip minus its side margin (null = the screen).
  final double? width;

  /// Height override, passed down from [BannerStrip]. The banner height was
  /// written out three times — the outer box, the slider, and the image inside
  /// it — so overriding one of them just letterboxed the other two.
  final double? height;

  /// Called with the id of a banner whose image could not be loaded, so the strip can drop it.
  final void Function(int id)? onImageFailed;

  const CarouselPageView({
    this.sliders,
    required this.place,
    this.width,
    this.height,
    this.onImageFailed,
    super.key,
  });

  @override
  Widget build(BuildContext context) => LookBuilder<CarouselStyle>(
        point: CarouselStyle.point,
        builder: (context, look) => _draw(context, look ?? CarouselStyle.base),
      );

  Widget _draw(BuildContext context, CarouselStyle carousel) {
    return ClipRRect(
      borderRadius: carousel.radius.radius,
      child: Stack(
        children: [
          CarouselSlider(
            items: List.generate(
              sliders?.length ?? 0,
              (index) => GestureDetector(
                onTap: () => openBanner(context, sliders![index]),
                child: sliders?[index].type == 'event'
                    ? EventSliderItem(
                        image: sliders?[index].img,
                        avatar: sliders?[index].avatar,
                        avatar2: sliders?[index].cpAvatar2,
                        name: sliders?[index].cpName,
                        name2: sliders?[index].cpName2,
                        eventType: sliders?[index].eventType,
                        width: width,
                      )
                    : ImageViewWidget(
                        url: sliders?[index].img ?? "",
                        boxFit: BoxFit.fill,
                        width: width ?? ScreenUtil().screenWidth,
                        detectError: () => onImageFailed?.call(sliders![index].id),
                      ),
              ),
            ),
            options: CarouselOptions(
              initialPage: 0,
              reverse: false,
              autoPlay: true,
              viewportFraction: 1,
              enableInfiniteScroll: true,
              height: height ?? carousel.height.h,
              autoPlayInterval: carousel.autoPlayInterval,
              autoPlayAnimationDuration: carousel.autoPlayAnimationDuration,
              autoPlayCurve: Curves.linear,
              enlargeCenterPage: false,
              onPageChanged: (index, reason) {
                di<GetCarouselBloc>()
                    .add(ChangeStripPage(place: place, index: index));
              },
            ),
          ),
          // one banner has nothing to page through: no dots
          if ((sliders?.length ?? 0) > 1)
          PositionedDirectional(
            start: carousel.indicatorStart,
            bottom: carousel.indicatorBottom,
            end: carousel.indicatorEnd,
            child: Padding(
              padding: EdgeInsets.symmetric(vertical: AppSpace.sm.h),
              child: BlocBuilder<GetCarouselBloc, GetCarouselState>(
                bloc: di<GetCarouselBloc>(),
                buildWhen: (prev, curr) =>
                    prev.pageOf(place) != curr.pageOf(place),
                builder: (context, state) {
                  final int currentIndex = state.pageOf(place);

                  return Row(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: List.generate(
                      sliders?.length ?? 0,
                      (index) {
                        bool isActive = index == currentIndex;

                        return AnimatedContainer(
                          duration: const Duration(milliseconds: 100),
                          margin: EdgeInsets.symmetric(horizontal: AppSpace.xs.w),
                          width: isActive
                              ? carousel.activeDotWidth
                              : carousel.inactiveDotWidth,
                          height: carousel.dotHeight,
                          decoration: BoxDecoration(
                            // Panel-driven: active dot uses the icon tint at full
                            // strength, inactive a reduced-opacity derivation of
                            // the SAME color (no hardcoded white/grey).
                            color: isActive
                                ? ColorManager.iconColor
                                : ColorManager.iconColor
                                    .withValues(alpha: 0.4),
                            borderRadius: BorderRadius.circular(AppRadius.full),
                          ),
                        );
                      },
                    ),
                  );
                },
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class EventSliderItem extends StatelessWidget {
  const EventSliderItem({
    super.key,
    required this.image,
    required this.avatar,
    required this.avatar2,
    required this.name,
    required this.name2,
    required this.eventType,
    this.width,
  });

  final String? image;
  final String? avatar;
  final String? avatar2;
  final String? name2;
  final String? name;
  final String? eventType;
  final double? width;

  @override
  Widget build(BuildContext context) {
    // each event add-on draws its own card (see HomeEventCard); a kind nobody registered shows its plain card image
    final card = homeEventCardFor(eventType);
    if (card != null) {
      return card.builder(
        context,
        HomeEventCardData(image: image, avatar: avatar, secondAvatar: avatar2, name: name, secondName: name2),
      );
    }
    return image == null
        ? const SizedBox()
        : ClipRRect(
            borderRadius: AppRadius.sm.radius,
            child: ImageViewWidget(
              width: width ?? ScreenUtil().screenWidth,
              boxFit: BoxFit.fill,
              url: image ?? '',
            ),
          );
  }
}
