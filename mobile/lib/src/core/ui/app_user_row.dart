import 'package:general/src/core/index.dart';

/// A person in a list: the avatar (the first letter of the name when there is no picture), the name and
/// the ID line under it, and a free [trailing] (a follow button, a chevron, a count).
///
/// [nameWidget] replaces the plain name when the name needs its own look (a gradient name); [name] is
/// still required because it makes the avatar letter. [id] is usually a `PublicIdView`.
class AppUserRow extends StatelessWidget {
  const AppUserRow({
    super.key,
    required this.name,
    this.image = '',
    this.nameWidget,
    this.id,
    this.trailing,
    this.onTap,
    this.onImageTap,
  });

  final String name;

  /// A full image URL; empty draws the initials.
  final String image;
  final Widget? nameWidget;
  final Widget? id;
  final Widget? trailing;
  final VoidCallback? onTap;

  /// A tap on the picture alone (a viewer); null leaves it part of the row tap.
  final VoidCallback? onImageTap;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      child: Padding(
        padding: EdgeInsetsDirectional.symmetric(
          horizontal: AppSpace.lg.w,
          vertical: AppSpace.md.h,
        ),
        child: Row(
          children: [
            GestureDetector(
              key: const ValueKey('app_user_row_image'),
              behavior: HitTestBehavior.opaque,
              onTap: onImageTap,
              child: UserImage(
                imageSize: AppSize.avatarMd.w,
                borderRadius: BorderRadius.circular(AppRadius.full),
                boxFit: BoxFit.cover,
                displayName: name,
                image: image,
              ),
            ),
            SizedBox(width: AppSpace.md.w),
            Expanded(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  nameWidget ??
                      Text(
                        name,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: context.bodyMedium
                            .size(15)
                            .w600
                            .colorExt(AppRole.textPrimary),
                      ),
                  if (id != null) ...[
                    SizedBox(height: AppSpace.xs.h),
                    id!,
                  ],
                ],
              ),
            ),
            if (trailing != null) ...[
              SizedBox(width: AppSpace.sm.w),
              trailing!,
            ],
          ],
        ),
      ),
    );
  }
}
