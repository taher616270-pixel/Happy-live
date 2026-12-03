import 'package:general/src/core/base/animated_asset_renderers.dart';
import 'package:general/src/core/index.dart';

/// What a picture stands for: a person is a circle, an entity (anything that is not a person) is a rounded square
/// whose corner is [AppRadius.entityRatio] of its side. One rule for the whole app; a screen says which it is and never draws a circle for a thing.
enum AvatarShape { person, entity }

class UserImage extends StatelessWidget {
  /// A person is the default. A thing passes [AvatarShape.entity] (or uses [EntityImage]); an explicit [borderRadius] still wins.
  final AvatarShape shape;
  final double? imageSize;
  final double? overlaySize;
  final double? imageWidth;
  final double? imageHeight;
  final String image;
  final String? overlay;
  final String? overlayType;
  final String? displayName;
  final BoxFit? boxFit;
  final Widget? child;
  final BoxBorder? border;
  final bool? isAsset;
  final BorderRadiusGeometry? borderRadius;

  const UserImage({
    this.shape = AvatarShape.person,
    this.child,
    this.imageHeight,
    this.imageWidth,
    required this.image,
    this.boxFit,
    this.imageSize,
    this.border,
    this.borderRadius,
    this.overlaySize,
    this.overlay,
    this.overlayType,
    this.isAsset,
    this.displayName,
    super.key,
  });

  BorderRadiusGeometry? get _radius {
    if (borderRadius != null) return borderRadius;
    if (shape == AvatarShape.person) return null;
    final side = imageSize ?? imageWidth ?? imageHeight ?? 70.w;
    return BorderRadius.circular(side * AppRadius.entityRatio);
  }

  @override
  Widget build(BuildContext context) {
    final radius = _radius;
    return Stack(
      alignment: Alignment.center,
      clipBehavior: Clip.none,
      children: [
        Container(
          width: imageSize,
          height: imageSize,
          decoration: BoxDecoration(
            border:
                border ?? Border.all(color: ColorManager.transparent, width: 0),
            borderRadius: radius ??
                BorderRadius.circular((overlaySize ?? imageSize ?? 70.w) / 2),
          ),
          child: ClipRRect(
            borderRadius:
                radius ?? ((overlaySize ?? imageSize ?? 70.w) / 2).radius,
            child: SizedBox(
              width: imageSize,
              height: imageSize,
              // Single fallback across the whole app: user image → initials.
              // The app logo is never used as an avatar placeholder.
              child: image.isNotEmpty && image != ""
                  ? ImageViewWidget(
                      url: image,
                      boxFit: boxFit ?? BoxFit.cover,
                      width: imageWidth ?? imageSize ?? 60.w,
                      height: imageHeight ?? imageSize ?? 60.w,
                      // Avatar context: failing URL → initials, never the logo.
                      displayName: displayName ?? '',
                    )
                  : InitialsAvatar(
                      name: (displayName != null &&
                              displayName!.trim().isNotEmpty)
                          ? displayName!
                          : '',
                      size: imageWidth ?? imageSize ?? 60.w,
                      borderRadius: radius is BorderRadius ? radius : null,
                    ),
            ),
          ),
        ),
        if (overlay != null && overlay!.trim().isNotEmpty)
          isAsset == true
              ? (overlay!.contains("svg")
                  ? Positioned.fill(
                      child: SvgPicture.asset(
                        overlay!,
                        width: overlaySize ?? 70.w,
                        height: overlaySize ?? 70.w,
                        fit: BoxFit.cover,
                      ),
                    )
                  : Positioned.fill(
                      child: Image.asset(
                        overlay!,
                        width: overlaySize ?? 70.w,
                        height: overlaySize ?? 70.w,
                        errorBuilder: (context, error, stackTrace) =>
                            const SizedBox.shrink(),
                      ),
                    ))
              : animatedRendererFor(overlayType ?? '') != null
                  ? Positioned(
                      child: RepaintBoundary(
                        child: AnimatedAsset(
                          kind: overlayType!,
                          request: AnimatedAssetRequest(
                            url: overlay ?? '',
                            width: overlaySize ?? 70.w,
                            height: overlaySize ?? 70.w,
                            fit: BoxFit.cover,
                            loop: true,
                            hideLoadingAndError: false,
                            pauseWhenHidden: true,
                          ),
                        ),
                      ),
                    )
                  : Positioned(
                      child: ImageViewWidget(
                        url: overlay ?? "",
                        boxFit: boxFit ?? BoxFit.cover,
                        width: overlaySize ?? 70.w,
                        height: overlaySize ?? 70.w,
                        isStopLoadingAndError: false,
                      ),
                    ),
        child ?? const SizedBox(),
      ],
    );
  }
}

/// The picture of an entity (anything that is not a person): a rounded square, never a circle.
/// A person's picture is [UserImage] with its default shape.
class EntityImage extends StatelessWidget {
  const EntityImage({
    super.key,
    required this.image,
    required this.size,
    this.name,
    this.boxFit,
    this.border,
    this.overlay,
    this.overlayType,
    this.overlaySize,
    this.isAsset,
    this.child,
  });

  final String image;
  final double size;
  final String? name;
  final BoxFit? boxFit;
  final BoxBorder? border;
  final String? overlay;
  final String? overlayType;
  final double? overlaySize;
  final bool? isAsset;
  final Widget? child;

  @override
  Widget build(BuildContext context) {
    return UserImage(
      shape: AvatarShape.entity,
      image: image,
      imageSize: size,
      displayName: name,
      boxFit: boxFit,
      border: border,
      overlay: overlay,
      overlayType: overlayType,
      overlaySize: overlaySize,
      isAsset: isAsset,
      child: child,
    );
  }
}
