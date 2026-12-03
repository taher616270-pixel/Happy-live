import 'package:general/src/core/index.dart';

/// The identity block at the top of a profile or menu screen: the avatar (the first letter of the name
/// when there is no picture), the name, and the ID line under it, both starting at the same edge.
class AppProfileHeader extends StatelessWidget {
  const AppProfileHeader({
    super.key,
    required this.name,
    this.image = '',
    this.id,
    this.trailing,
  });

  final String name;

  /// A full image URL; empty draws the initials.
  final String image;

  /// The ID line (the public ID view); drawn under the name.
  final Widget? id;

  /// At the end of the block (an edit button).
  final Widget? trailing;

  @override
  Widget build(BuildContext context) {
    return AppCard(
      padding: EdgeInsetsDirectional.symmetric(
        horizontal: AppSpace.lg.w,
        vertical: AppSpace.md.h,
      ),
      child: Row(
        children: [
          UserImage(
            key: const ValueKey('me_avatar'),
            imageSize: AppSize.avatarLg.w,
            borderRadius: BorderRadius.circular(AppRadius.full),
            boxFit: BoxFit.cover,
            displayName: name,
            image: image,
          ),
          SizedBox(width: AppSpace.md.w),
          Expanded(
            child: Column(
              mainAxisAlignment: MainAxisAlignment.center,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  name,
                  key: const ValueKey('me_name'),
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: context.bodyMedium
                      .w600
                      .size(16)
                      .colorExt(AppRole.textPrimary),
                ),
                if (id != null) ...[SizedBox(height: AppSpace.xs.h), id!],
              ],
            ),
          ),
          if (trailing != null) trailing!,
        ],
      ),
    );
  }
}
