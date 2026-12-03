import 'package:general/src/features/profile/profile_user_fields.dart';
import 'package:carousel_slider/carousel_slider.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/entities/user_entity.dart';
import 'package:general/src/features/profile/profile_default_cover.dart';
import 'package:general/src/features/profile/presentation/common/profile_full_cover.dart';

class UserImagesCarousel extends StatefulWidget {
  final UserEntity? userData;

  const UserImagesCarousel({this.userData, super.key});

  @override
  State<UserImagesCarousel> createState() => _UserImagesCarousel();
}

class _UserImagesCarousel extends State<UserImagesCarousel> {
  int _currentIndex = 0;

  @override
  Widget build(BuildContext context) {
    return widget.userData?.images != null &&
            widget.userData!.images!.isNotEmpty
        ? Stack(
          alignment: Alignment.bottomCenter,
          children: [
            CarouselSlider(
              items: List.generate(
                widget.userData!.images?.length ?? 0,
                (index) => InkWell(
                  onTap: () => AppImageViewer.show(
                    context,
                    urls: [
                      for (final image in widget.userData!.images!)
                        image.img,
                    ],
                    initialIndex: index,
                  ),
                  child: ProfileFullCover(
                    url: widget.userData!.images?[index].img ?? '',
                  ),
                ),
              ),
              options: CarouselOptions(
                initialPage: 0,
                height: double.infinity,
                aspectRatio: 16 / 9,
                viewportFraction: 1.0,
                autoPlay: true,
                autoPlayInterval: const Duration(seconds: 3),
                autoPlayCurve: Curves.easeInOut,
                enableInfiniteScroll:
                    widget.userData!.images!.length <= 1 ? false : true,
                scrollDirection: Axis.horizontal,
                onPageChanged: (index, reason) {
                  setState(() => _currentIndex = index);
                },
              ),
            ),
            Padding(
              padding: context.paddingSymmetric(vertical: 8),
              child: Row(
                mainAxisAlignment: MainAxisAlignment.center,
                children:
                    widget.userData!.images!.asMap().entries.map((entry) {
                      return Container(
                        width: 5.w,
                        height: 5.h,
                        margin: context.paddingSymmetric(horizontal: 3),
                        decoration: BoxDecoration(
                          borderRadius: BorderRadius.circular(AppRadius.md.r),
                          shape: BoxShape.rectangle,
                          color:
                              _currentIndex == entry.key
                                  ? AppRole.onDark
                                  : AppRole.onDark.withValues(alpha: (0.5)),
                        ),
                      );
                    }).toList(),
              ),
            ),
          ],
        )
        : const Stack(
          fit: StackFit.expand,
          children: [ProfileDefaultCoverView(), ProfileCoverScrim()],
        );
  }
}
