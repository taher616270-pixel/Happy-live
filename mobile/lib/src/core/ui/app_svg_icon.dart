import 'package:general/src/core/index.dart';

/// The kit's own line icons (ours, drawn on a 24 grid with a 1.8 round stroke, one colour): files in `assets/icons/kit/`.
enum AppSvg {
  search('search'),
  image('image'),
  heart('heart'),
  heartFilled('heart_filled'),
  comment('comment'),
  share('share'),
  eye('eye'),
  flame('flame'),
  more('more'),
  plus('plus'),
  close('close'),

  /// Points the way a "back" arrow points in a left-to-right screen; [AppSvgIcon] turns it round in a right-to-left one.
  back('back'),

  /// Points the way a "reply" arrow points in a left-to-right screen; turned round in a right-to-left one, like [back].
  reply('reply'),
  mic('mic'),
  file('file'),
  video('video'),
  empty('empty'),
  cloudOff('cloud_off');

  const AppSvg(this.stem);

  /// The file name without its extension.
  final String stem;

  String get asset => 'assets/icons/kit/$stem.svg';
}

/// One of [AppSvg], in one colour (a role: the caller passes it, the default is the text ink) and a size from the kit scale.
/// Decorative: hidden from screen readers unless [semanticLabel] is given. [AppSvg.back] and [AppSvg.reply] mirror themselves in a right-to-left screen.
class AppSvgIcon extends StatelessWidget {
  const AppSvgIcon(this.icon, {super.key, this.size = AppSize.icon, this.color, this.semanticLabel});

  final AppSvg icon;

  /// Logical pixels, scaled with `.h` like [AppIcon].
  final double size;
  final Color? color;
  final String? semanticLabel;

  @override
  Widget build(BuildContext context) {
    final double s = size.h;
    Widget picture = SvgPicture.asset(
      icon.asset,
      width: s,
      height: s,
      colorFilter: ColorFilter.mode(color ?? AppRole.textPrimary, BlendMode.srcIn),
      semanticsLabel: semanticLabel,
      excludeFromSemantics: semanticLabel == null,
    );
    if ((icon == AppSvg.back || icon == AppSvg.reply) && Directionality.of(context) == TextDirection.rtl) {
      picture = Transform.flip(flipX: true, child: picture);
    }
    // Centered with the child's own size: a parent that gives a tight box (a SizedBox of 44) must not stretch the icon.
    return Center(widthFactor: 1, heightFactor: 1, child: SizedBox(key: ValueKey('svg_${icon.stem}'), width: s, height: s, child: picture));
  }
}
