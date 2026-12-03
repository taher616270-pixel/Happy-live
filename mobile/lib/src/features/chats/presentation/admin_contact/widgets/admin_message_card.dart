import 'package:general/src/core/index.dart';

class AdminMessageCard extends StatelessWidget {
  final String content;
  final String created;
  final String img;
  final String url;
  final String title;
  final String avatar;

  const AdminMessageCard({
    super.key,
    required this.content,
    required this.title,
    required this.created,
    required this.img,
    required this.url,
    this.avatar = '',
  });

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: () => Methods.safeLaunchUrl(url),
      child: Padding(
        padding: context.paddingSymmetric(vertical: AppSpace.xs),
        child: Column(
          children: [
            Text(
              created,
              style: context.bodyMedium.colorExt(
                ColorManager.secondaryText.withValues(alpha: (0.6)),
              ),
            ),
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Padding(
                  padding: context.paddingOnly(start: AppSpace.lg, top: AppSpace.xs),
                  child: Container(
                    width: 50.w,
                    height: 50.h,
                    decoration: BoxDecoration(
                      shape: BoxShape.circle,
                      image: avatar.isEmpty
                          ? DecorationImage(
                              image: AssetImage(AssetsManager.logo),
                              fit: BoxFit.cover,
                            )
                          : null,
                    ),
                    clipBehavior: Clip.hardEdge,
                    child: avatar.isEmpty
                        ? null
                        : ImageViewWidget(url: avatar, boxFit: BoxFit.cover),
                  ),
                ),
                AppSpace.xs.wBox,
                ConstrainedBox(
                  constraints: BoxConstraints(
                    maxWidth: 295.w,
                  ),
                  child: Container(
                    clipBehavior: Clip.hardEdge,
                    margin:
                        context.paddingSymmetric(horizontal: AppSpace.xs, vertical: AppSpace.sm),
                    decoration: BoxDecoration(
                      color: ColorManager.surfaceCardColor,
                      borderRadius: BorderRadius.only(
                        topRight: 15.radiusCircular,
                        topLeft: 15.radiusCircular,
                        bottomRight: 10.radiusCircular,
                        bottomLeft: 10.radiusCircular,
                      ),
                    ),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        if (img.isNotEmpty)
                          InkWell(
                            onTap: () {
                              showAppBottomSheet(context, bare: true, child: AppScaffold(
                                  fixedDark: true,
                                  title: '',
                                  body: InteractiveViewer(
                                    child: Container(
                                      padding: context.paddingAll(AppSpace.sm),
                                      child: Center(
                                        child: ImageViewWidget(
                                          url: img,
                                          boxFit: BoxFit.cover,
                                        ),
                                      ),
                                    ),
                                  ),
                                ),
                              );
                            },
                            child: Container(
                              height: 200.h,
                              width: ScreenUtil().screenWidth,
                              decoration: BoxDecoration(
                                borderRadius: BorderRadius.only(
                                  topLeft: 15.radiusCircular,
                                  topRight: 15.radiusCircular,
                                ),
                              ),
                              clipBehavior: Clip.hardEdge,
                              child: ImageViewWidget(
                                url: img,
                                boxFit: BoxFit.cover,
                              ),
                            ),
                          ),
                        Padding(
                          padding: context.paddingAll(AppSpace.sm),
                          child: Text(
                            title,
                            style: context.bodyMedium.size(14).colorExt(
                                ColorManager.secondaryText
                                    .withValues(alpha: 0.8)),
                          ),
                        ),
                        AppDivider(
                          color: AppRole.border,
                          thickness: 0.5,
                        ),
                        Padding(
                          padding: context.paddingAll(AppSpace.lg),
                          child: Text(
                            content,
                            style: context.bodyMedium
                                .size(14)
                                .colorExt(ColorManager.textPrimary),
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}
