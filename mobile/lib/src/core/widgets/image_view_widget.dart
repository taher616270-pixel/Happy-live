import 'dart:io';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/base/animated_asset_renderers.dart';

class ImageViewWidget extends StatelessWidget {
  final String url;
  final bool isLocal;
  final double? width;
  final double? height;
  final double? maxHeight;
  final double? widthLoading;
  final double? heightLoading;
  final double? widthError;
  final double? heightError;
  final double? radius;
  final double? scale;
  final BoxFit? boxFit;
  final BoxShape? shape;
  final Widget? child;
  final EdgeInsetsDirectional? padding;
  final EdgeInsetsDirectional? margin;
  final Border? border;
  final bool? skipLoadingPlaceholder;
  final bool? wrapsChild;
  /// Builds the ready file itself (a stretched art, a sliced one); [fallback] draws it plain.
  final Widget Function(String filePath, Widget Function() fallback)? fileBuilder;
  final bool? centerShimmer;
  final bool isStopLoadingAndError;
  final bool hideStates;
  final void Function()? detectError;
  final bool? oneShot;
  final bool showLoadingIndicator;
  final bool canRetry;

  /// When non-null, marks this as an AVATAR: on load failure it falls back to
  /// the user's initials (InitialsAvatar) instead of the app logo. Pass an
  /// empty string for an avatar with no known name (renders '?').
  final String? displayName;

  /// The placeholder drawn on an empty/failed image instead of the app logo.
  final ImageFallbackBuilder? fallbackBuilder;

  /// When true the empty/failed fallback keeps the BRAND APP LOGO. Defaults to
  /// FALSE so a photoless image NEVER shows the brand logo — the generic
  /// fallback is the neutral [PersonPlaceholder]. Set true ONLY at genuine
  /// brand-logo slots.
  final bool fallbackToLogo;

  const ImageViewWidget({
    required this.url,
    super.key,
    this.isLocal = false,
    this.height,
    this.width,
    this.padding,
    this.shape,
    this.boxFit,
    this.margin,
    this.border,
    this.child,
    this.radius,
    this.skipLoadingPlaceholder,
    this.widthError,
    this.heightError,
    this.wrapsChild = false,
    this.fileBuilder,
    this.centerShimmer = false,
    this.heightLoading,
    this.scale,
    this.maxHeight,
    this.widthLoading,
    this.detectError,
    this.isStopLoadingAndError = true,
    this.hideStates = false,
    this.oneShot = false,
    this.showLoadingIndicator = false,
    this.canRetry = false,
    this.displayName,
    this.fallbackBuilder,
    this.fallbackToLogo = false,
  });

  @override
  Widget build(BuildContext context) {
    if (isLocal) {
      return Container(
        height: height,
        width: width,
        margin: margin,
        padding: padding,
        decoration: BoxDecoration(
          shape: shape ?? BoxShape.rectangle,
          borderRadius:
              shape == BoxShape.circle ? null : BorderRadius.circular(radius ?? 0),
          image: DecorationImage(
            fit: boxFit ?? BoxFit.cover,
            scale: scale ?? 1,
            image: FileImage(File(url)),
          ),
        ),
        child: child,
      );
    }

    final lower = url.toLowerCase();
    final isSvg = lower.endsWith('.svg');
    final animated = animatedRendererForUrl(url);

    if (isSvg) {
      return CacheSvgWidget(
        url: url,
        height: height,
        width: width,
        padding: padding,
        shape: shape,
        boxFit: boxFit,
        margin: margin,
        border: border,
        radius: radius,
        skipLoadingPlaceholder: skipLoadingPlaceholder,
        widthError: widthError,
        heightError: heightError,
        wrapsChild: wrapsChild,
        centerShimmer: centerShimmer,
        heightLoading: heightLoading,
        widthLoading: widthLoading,
        detectError: detectError,
        isStopLoadingAndError: isStopLoadingAndError,
        hideStates: hideStates,
        oneShot: oneShot,
        displayName: displayName,
        fallbackToLogo: fallbackToLogo,
        child: child,
      );
    }

    if (animated != null) {
      return AnimatedAsset(
        kind: animated.kind,
        request: AnimatedAssetRequest(
          url: url,
          height: height,
          width: width,
          fit: boxFit,
          radius: radius,
          shape: shape,
          detectError: detectError,
          // [oneShot] is a DRAWING flag, the same one the image and svg branches
          // read ("a one-shot icon renders nothing instead of an error frame"), and
          // this is the only branch that also has playback to decide: an icon is
          // drawn as a single pass, not a loop.
          //
          // It is never handed to a player's queue-ownership flag: nothing routed
          // through this widget owns an animation queue, the overlay mounts its
          // own players.
          loop: !(oneShot ?? false),
          playOnce: oneShot ?? false,
          hideStates: hideStates,
          hideLoadingAndError: isStopLoadingAndError,
          // A picture never makes a sound: a medal, a badge or an icon drawn here
          // is silent. Players that must have sound (entrance, gifts) mount their own.
          muted: true,
        ),
      );
    }

    return CacheImageWidget(
      url: url,
      height: height,
      width: width,
      padding: padding,
      shape: shape,
      boxFit: boxFit,
      margin: margin,
      border: border,
      radius: radius,
      skipLoadingPlaceholder: skipLoadingPlaceholder,
      widthError: widthError,
      heightError: heightError,
      wrapsChild: wrapsChild,
      fileBuilder: fileBuilder,
      centerShimmer: centerShimmer,
      heightLoading: heightLoading,
      scale: scale,
      maxHeight: maxHeight,
      widthLoading: widthLoading,
      detectError: detectError,
      isStopLoadingAndError: isStopLoadingAndError,
      hideStates: hideStates,
      oneShot: oneShot,
      showLoadingIndicator: showLoadingIndicator,
      canRetry: canRetry,
      displayName: displayName,
      fallbackBuilder: fallbackBuilder,
      fallbackToLogo: fallbackToLogo,
      child: child,
    );
  }
}
