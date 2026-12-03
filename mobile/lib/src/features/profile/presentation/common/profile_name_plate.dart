import 'package:general/src/core/index.dart';

class ProfileNamePlate extends StatelessWidget {
  final String? image;
  final BoxFit? boxFit;
  final double? height;
  final double? width;
  final bool isComment;

  const ProfileNamePlate({
    this.image,
    super.key,
    this.boxFit,
    this.height,
    this.width,
    this.isComment = false,
  });

  @override
  Widget build(BuildContext context) {
    return image == null || (image ?? '').isEmpty
        ? const SizedBox()
        : ImageViewWidget(
            url: image ?? "",
            width: width ?? 35.w,
            height: height ?? 18.h,
            boxFit: boxFit ?? BoxFit.fill,
            radius: 20,
          );
  }
}
