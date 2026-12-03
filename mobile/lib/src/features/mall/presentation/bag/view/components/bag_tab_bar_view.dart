part of '../bag_page.dart';

class BagTabBarView extends StatelessWidget {
  final List<MyBagEntity> bagList;
  final MyBagEntity? selectedItem;
  final bool isLoading;
  final MallOrBagType tabType;

  const BagTabBarView({
    required this.bagList,
    required this.selectedItem,
    required this.tabType,
    super.key,
    this.isLoading = false,
  });

  /// The item the Use / Un use button acts on: the explicit selection if it is
  /// in the list, else the worn item, else none (the button is not shown).
  /// Never "the first item" (app#150: that took off the wrong item).
  static MyBagEntity? targetOf(
      List<MyBagEntity> bagList, MyBagEntity? selectedItem) {
    if (selectedItem != null) {
      for (final e in bagList) {
        if (e.id == selectedItem.id) return e;
      }
    }
    for (final e in bagList) {
      if (e.isUsed) return e;
    }
    return null;
  }

  /// The gift of a bag item goes by the small id (users.id) of the person picked: the number drawn on his name
  /// (the public ID drawn on it) is only for finding him (owner 2026-11-05).
  static SendBagParam sendParamOf(MyBagEntity item, UserEntity user) => SendBagParam(
        itemId: '${item.id}',
        userId: user.id?.toString() ?? '',
        targetId: '${item.targetId}',
      );

  @override
  Widget build(BuildContext context) {
    final target = targetOf(bagList, selectedItem);
    return Column(
      children: [
        Expanded(
          child: RefreshIndicatorWidget(
            onRefresh: () async {
              di<MyBagBloc>().add(loadBagEventFor(StoreTab.of(tabType)));
            },
            child: GridView.builder(
              padding: context.paddingSymmetric(horizontal: AppSpace.sm),
              itemCount: bagList.isEmpty ? 10 : bagList.length,
              shrinkWrap: true,
              gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
                crossAxisCount: 2,
                childAspectRatio: .74,
                crossAxisSpacing: 8,
                mainAxisSpacing: 8,
              ),
              itemBuilder: (context, index) {
                return Skeletonizer(
                  enabled: isLoading,
                  child: BagProductItem(
                    data: bagList[index],
                    tabType: tabType,
                  ),
                );
              },
            ),
          ),
        ),
        if (target != null) ...{
          Container(
            width: ScreenUtil().screenWidth,
            padding: EdgeInsets.symmetric(horizontal: AppSpace.xl.w, vertical: AppSpace.xl.h),
            decoration: BoxDecoration(
              borderRadius: AppRadius.sm.radius,
              color: ColorManager.surfaceCardColor,
            ),
            child: Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                AppSpace.xs.wBox,
                const Spacer(flex: 1),
                AppSpace.xs.wBox,
                BlocBuilder<MyBagBloc, MyBagState>(
                  bloc: di<MyBagBloc>(),
                  buildWhen: (prev, curr) => false,
                  builder: (context, state) {
                    final item = target;
                    return Expanded(
                      child: Row(
                        children: [
                          if (item.canBeSent)
                            Expanded(
                              child: AppButton.solid(
                                title: StringManager.send.tr(),
                                height: 30.h,
                                isLoading: false,
                                padding: context.paddingZero(),
                                buttonColor: ColorManager.transparent,
                                borderColor: AppRole.actionInk,
                                style: context.bodyMedium.w600
                                    .colorExt(AppRole.actionInk),
                                onTap: () {
                                  Methods.printLog(
                                      'selectedItem ${item.id.toString()}');

                                  customModalBottomSheet(
                                    context,
                                    radius: 0,
                                    height: ScreenUtil().screenHeight,
                                    child: MallSendSheet(
                                      onSend: (sheetContext, user) async {
                                        di<BagSendBloc>().add(
                                          SendBagItemEvent(
                                            param: sendParamOf(item, user),
                                            context: sheetContext,
                                          ),
                                        );
                                      },
                                    ),
                                  );
                                },
                              ),
                            ),
                          AppSpace.sm.wBox,
                          Expanded(
                            child: AppButton.solid(
                              onTap: () {
                                AppDialog.open<void>(
                                  context: context,
                                  builder: (_) => AppDialog.animated(
                                    title: MallStrings.myBag.tr(),
                                    conText: (item.isUsed)
                                        ? MallStrings.unUse
                                        : MallStrings.use,
                                    onTap: () {
                                      final bagItem = item;
                                      final isUsed = bagItem.isUsed;

                                      final tab = StoreTab.of(tabType);
                                      final eventType = tab.bagSelectIndex;
                                      final typeCode = tab.takeOffCode;

                                      if (isUsed) {
                                        di<UseUnUseBloc>().add(
                                          UnUseEvent(
                                            param: UseUnUseBagItemParam(
                                              itemId: bagItem.id.toString(),
                                              type: typeCode,
                                            ),
                                            tabType: tabType,
                                          ),
                                        );
                                        di<MyBagBloc>().add(
                                          SelectBagItemEvent(
                                            selectedItem: null,
                                            type: eventType,
                                          ),
                                        );
                                      } else {
                                        di<UseUnUseBloc>().add(
                                          UseEvent(
                                            param: UseUnUseBagItemParam(
                                              itemId: bagItem.id.toString(),
                                              type: typeCode,
                                            ),
                                            tabType: tabType,
                                          ),
                                        );
                                        di<MyBagBloc>().add(
                                          SelectBagItemEvent(
                                            selectedItem: bagItem,
                                            type: eventType,
                                          ),
                                        );
                                      }

                                      Navigator.pop(context);
                                    },
                                    child: ImageViewWidget(
                                      url: item.image ?? '',
                                      width: 90.w,
                                      height: 80.h,
                                      boxFit: BoxFit.contain,
                                    ),
                                  ),
                                );
                              },
                              height: 30.h,
                              padding: context.paddingZero(),
                              isLoading: false,
                              title: (item.isUsed)
                                  ? MallStrings.unUse.tr()
                                  : MallStrings.use.tr(),
                              buttonColor: AppRole.accent,
                              borderColor: AppRole.primaryEdge,
                              style: context.bodyMedium.w600
                                  .colorExt(AppRole.onAccent),
                            ),
                          ),
                        ],
                      ),
                    );
                  },
                ),
              ],
            ),
          ),
        }
      ],
    );
  }
}
