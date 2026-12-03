part of 'package:general/src/features/profile/presentation/profile/view/profile_screen.dart';

class _ProfileBody extends StatelessWidget {
  const _ProfileBody({required this.data});

  final MyDataEntity data;

  @override
  Widget build(BuildContext context) {
    final user = MyDataModel.getInstance().convertMyDataEntityToUserEntity(
      data,
    );
    return Padding(
      padding: context.paddingSymmetric(horizontal: 14),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.center,
        children: [
          12.hBox,
          Container(
            width: double.infinity,
            clipBehavior: Clip.antiAlias,
            decoration: ColorManager.cardDecoration(
              borderRadius: 20.radius,
              border: Border.all(color: ColorManager.cardBorderColor),
            ),
            child: Column(
              children: [
                Container(
                  padding: context.paddingOnly(
                    start: 14,
                    end: 14,
                    top: 16,
                    bottom: 14,
                  ),
                  decoration: BoxDecoration(
                    gradient: LinearGradient(
                      begin: Alignment.topCenter,
                      end: Alignment.bottomCenter,
                      colors: [
                        ColorManager.primary.withValues(alpha: 0.14),
                        ColorManager.transparent,
                      ],
                    ),
                  ),
                  child: UserInfoRow(user_: user),
                ),
                // what other features put under the name and picture (a badge line, a level bar)
                const MenuHeaderSlot(),
                ...[
                  const AppDivider(),
                  Padding(
                    padding: context.paddingSymmetric(
                      horizontal: 8,
                      vertical: 14,
                    ),
                    child: FFLFBody(
                      isMyProfile: true,
                      data: user,
                    ),
                  ),
                ],
              ],
            ),
          ),
          if (MenuGridCard.tilesIn(context).isNotEmpty) ...[
            14.hBox,
            const MenuGridCard(),
          ],
          14.hBox,
          const ThirdCardBody(
            beforeRows: ['level'],
            afterRows: ['charge_agency'],
          ),
          14.hBox,
        ],
      ),
    );
  }
}
