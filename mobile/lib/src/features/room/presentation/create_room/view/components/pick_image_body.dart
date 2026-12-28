part of '../create_room_page.dart';

class PickImageBody extends StatelessWidget {
  final String? image;
  const PickImageBody({super.key, this.image});

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<CreateRoomBloc, CreateRoomStates>(
      bloc: di<CreateRoomBloc>(),
      buildWhen: (prev, curr) => prev.image != curr.image,
      builder: (context, state) {
        return GestureDetector(
          // Whole cover area tappable, camera badge included: with the
          // default deferToChild the badge overhanging the image and any
          // transparent part of the stack swallowed the tap.
          behavior: HitTestBehavior.opaque,
          // Open the picker synchronously from the tap itself: sending the
          // tap through the bloc first lands the browser file-input click
          // outside the tap's user activation, and Safari drops it, so the
          // chooser never opened. The bloc only validates the result.
          onTap: () async {
            final picked = await Methods.pickImageSafely(
              ImagePicker(),
              source: ImageSource.gallery,
            );
            di<CreateRoomBloc>().add(RoomImagePicked(picked));
          },
          child: state.image != null
              ? Stack(
                  clipBehavior: Clip.none,
                  alignment: Alignment.bottomRight,
                  children: [
                    FutureBuilder(
                      future: state.image!.readAsBytes(),
                      builder: (context, snapshot) => Container(
                        height: 100.h,
                        width: 100.w,
                        decoration: BoxDecoration(
                          color: ColorManager.white.withValues(alpha: (0.3)),
                          borderRadius: BorderRadius.circular(100.w * AppRadius.entityRatio),
                          image: snapshot.hasData ? DecorationImage(fit: BoxFit.cover, image: MemoryImage(snapshot.data!)) : null,
                        ),
                      ),
                    ),
                    Positioned(
                      bottom: -5.h,
                      right: 10,
                      child: Container(width: 24.r, height: 24.r, decoration: const BoxDecoration(color: PinnedColors.gold, shape: BoxShape.circle), child: Icon(Icons.camera_alt_rounded, size: 12.r)),
                    )
                  ],
                )
              : image == null || image == ""
                  ? Stack(
                      alignment: Alignment.bottomRight,
                      clipBehavior: Clip.none,
                      children: [
                        ClipRRect(borderRadius: BorderRadius.circular(80.w * AppRadius.entityRatio), child: Image.asset(AssetsManager.logo, width: 80.w, height: 80.w, fit: BoxFit.cover)),
                        Positioned(
                          bottom: -6.h,
                          right: 8.w,
                          child: Container(width: 24.r, height: 24.r, decoration: const BoxDecoration(color: PinnedColors.gold, shape: BoxShape.circle), child: Icon(Icons.camera_alt_rounded, size: 12.r)),
                        )
                      ],
                    )
                  : Stack(
                      clipBehavior: Clip.none,
                      alignment: Alignment.bottomRight,
                      children: [
                        ImageViewWidget(
                          height: 100.h,
                          width: 100.w,
                          url: image ?? "",
                          radius: 100.w * AppRadius.entityRatio,
                          boxFit: BoxFit.cover,
                        ),
                        Positioned(
                          bottom: -5.h,
                          right: 10,
                          child: Container(width: 24.r, height: 24.r, decoration: const BoxDecoration(color: PinnedColors.gold, shape: BoxShape.circle), child: Icon(Icons.camera_alt_rounded, size: 12.r)),
                        )
                      ],
                    ),
        );
      },
    );
  }
}
