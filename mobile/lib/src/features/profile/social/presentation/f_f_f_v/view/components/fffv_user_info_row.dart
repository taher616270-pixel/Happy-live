part of 'package:general/src/features/profile/social/presentation/f_f_f_v/view/page/f_f_f_screen.dart';

class FFFVUserInfoRow extends StatelessWidget {
  final UserEntity user;
  final Widget? endIcon;
  final bool? shimmerName;
  final VoidCallback? select;

  const FFFVUserInfoRow({
    required this.user,
    this.endIcon,
    super.key,
    this.shimmerName,
    this.select,
  });

  @override
  Widget build(BuildContext context) {
    final String colorCode = ProfileNameLook.of(user.extras).nameColor;
    final Color? parsedColor = Methods.safeHexColor(colorCode);
    final bool hasValidColor = parsedColor != null;
    final Color resolvedColor = parsedColor ?? AppRole.textPrimary;
    final look = ProfileNameLook.of(user.extras);
    return AppUserRow(
      name: user.name ?? '',
      image: EndPoints.getImage(user.profile?.image ?? ''),
      onTap: select ??
          () {
            Methods().userProfileNavigator(context: context, userId: '${user.id}');
          },
      nameWidget: GradientNameText(
        shimmer: hasValidColor,
        width: 150.w,
        text: '${user.name}',
        color: resolvedColor,
        mainAxisAlignment: MainAxisAlignment.start,
        textAlign: TextAlign.start,
        textStyle: context.bodyMedium.size(15).w600.colorExt(resolvedColor),
      ),
      id: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          if (look.exists && look.grade != 0) PlaceView('vip.badge', args: fffvVipBadgeArgs(look.emblem, user.extras, 15.h)),
          PlaceView('levels.badge', args: {'image': ProfileTiers.of(user.extras).senderPlate, 'height': 30.h, 'width': 30.w}),
          PlaceView('levels.badge', args: {'image': ProfileTiers.of(user.extras).receiverPlate, 'height': 30.h, 'width': 30.w}),
        ],
      ),
      trailing: endIcon,
    );
  }
}

/// The `vip.badge` place args of a person's VIP plate in the lists: a height and the shape the server sent (`vip_aspect`, width / height), never
/// a width, so the plate is fitted and not stretched. Without a shape the badge draws its own 3:1.
Map<String, Object?> fffvVipBadgeArgs(String image, UserExtras? extras, double height) {
  final raw = extras?.text('vip_aspect') ?? '';
  final value = double.tryParse(raw.isNotEmpty ? raw : '${extras?.object('vip')?['vip_aspect'] ?? ''}');
  return {
    'image': image,
    'height': height,
    if (value != null && value > 0) 'aspect': value,
  };
}
