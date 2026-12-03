import 'dart:ui' show ImageFilter;

import 'package:general/src/core/index.dart';

/// One cover picture drawn whole: the picture itself with `BoxFit.contain` inside the box it is given, and the
/// space around it filled with a blurred copy of the same picture, so tall and wide covers both keep the header clean.
///
/// [imageBuilder] draws the picture for a fit (the default is the network image); a test passes real pixels.
class ProfileFullCover extends StatelessWidget {
  const ProfileFullCover({super.key, required this.url, this.imageBuilder});

  final String url;
  final Widget Function(BoxFit fit)? imageBuilder;

  static const double _blurSigma = 28;

  /// The blurred copy is drawn bigger than the box so its soft edges fall outside it.
  static const double _blurScale = 1.2;
  static const double _blurDim = 0.35;

  Widget _image(BoxFit fit) =>
      imageBuilder?.call(fit) ??
      ImageViewWidget(
        url: url,
        boxFit: fit,
        width: double.infinity,
        height: double.infinity,
      );

  @override
  Widget build(BuildContext context) {
    return Stack(
      fit: StackFit.expand,
      children: [
        // The blur is its own layer: it is painted once per picture, not again while the page swipes.
        RepaintBoundary(
          child: ClipRect(
            child: Transform.scale(
              scale: _blurScale,
              child: ImageFiltered(
                key: const ValueKey('cover_blur'),
                imageFilter: ImageFilter.blur(
                  sigmaX: _blurSigma,
                  sigmaY: _blurSigma,
                ),
                child: _image(BoxFit.cover),
              ),
            ),
          ),
        ),
        ColoredBox(color: AppRole.shadow(_blurDim)),
        KeyedSubtree(
          key: const ValueKey('cover_full'),
          child: _image(BoxFit.contain),
        ),
        const ProfileCoverScrim(),
      ],
    );
  }
}

/// The dark fade behind the identity block of the big profile (name, chips, marks, medals), as tall as the block: it grows with what the block
/// holds, so the white name stays readable on a light picture. It fades in over the top eighth and lets taps through to the cover.
class ProfileIdentityScrim extends StatelessWidget {
  const ProfileIdentityScrim({super.key, required this.child});

  final Widget child;

  static const double opacity = 0.6;

  @override
  Widget build(BuildContext context) {
    return Stack(
      children: [
        Positioned.fill(
          child: IgnorePointer(
            child: DecoratedBox(
              key: const ValueKey('identity_scrim'),
              decoration: BoxDecoration(
                gradient: LinearGradient(
                  begin: Alignment.topCenter,
                  end: Alignment.bottomCenter,
                  colors: [ColorManager.transparent, AppRole.shadow(opacity)],
                  stops: const [0, 0.12],
                ),
              ),
            ),
          ),
        ),
        child,
      ],
    );
  }
}

/// The dark fade from the bottom edge of a cover, so the name and the ID stay readable on a light picture. It is the only scrim of the
/// header, drawn over the picture and its blur.
class ProfileCoverScrim extends StatelessWidget {
  const ProfileCoverScrim({super.key});

  static const double heightFactor = 0.35;
  static const double opacity = 0.65;

  @override
  Widget build(BuildContext context) {
    return Align(
      alignment: Alignment.bottomCenter,
      child: FractionallySizedBox(
        heightFactor: heightFactor,
        widthFactor: 1,
        child: IgnorePointer(
          child: DecoratedBox(
            key: const ValueKey('cover_scrim'),
            decoration: BoxDecoration(
              gradient: LinearGradient(
                begin: Alignment.bottomCenter,
                end: Alignment.topCenter,
                colors: [
                  AppRole.shadow(opacity),
                  ColorManager.transparent,
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}
