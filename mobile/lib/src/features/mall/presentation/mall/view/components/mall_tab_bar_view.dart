part of '../mall_page.dart';

class _MallTabBarView extends StatefulWidget {
  final List<MallEntity> mall;

  final MallOrBagType tabType;
  final int wareType;
  final bool isLoading;

  const _MallTabBarView({
    super.key,
    required this.mall,
    required this.tabType,
    required this.wareType,
    this.isLoading = false,
  });

  @override
  State<_MallTabBarView> createState() => _MallTabBarViewState();
}

class _MallTabBarViewState extends State<_MallTabBarView> {
  @override
  void initState() {
    di<MallBloc>().add(
      SelectMallItemEvent(
        selectedItem: widget.mall.isEmpty ? const MallEntity() : widget.mall[0],
      ),
    );
    super.initState();
  }

  @override
  Widget build(BuildContext context) {
    return Column(
      children: [
        Expanded(
          child: RefreshIndicatorWidget(
            onRefresh: () async {
              di<MallBloc>().add(
                GetMallTabEvent(wareType: widget.wareType),
              );
            },
            child: GridView.builder(
              padding: context.paddingSymmetric(horizontal: AppSpace.sm),
              itemCount: widget.mall.length,
              gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
                crossAxisCount: 2,
                childAspectRatio: .88,
                mainAxisSpacing: 8,
                crossAxisSpacing: 8,
              ),
              itemBuilder: (context, index) {
                return InkWell(
                  onTap: () {
                    di<MallBloc>().add(
                      SelectMallItemEvent(selectedItem: widget.mall[index]),
                    );
                  },
                  child: MallProductItem(
                    data: widget.mall[index],
                    tabType: widget.tabType,
                    wareType: widget.wareType,
                    isLoading: widget.isLoading,
                    isSelected:
                        (di<MallBloc>().state.selectedItem?.id ==
                            widget.mall[index].id),
                  ),
                );
              },
            ),
          ),
        ),
        if (widget.mall.any((item) => item.hasPrice))
        Container(
          width: ScreenUtil().screenWidth,
          padding: EdgeInsets.all(AppSpace.xl.r),
          decoration: BoxDecoration(
            borderRadius: AppRadius.sm.radius,
            color: AppRole.surface,
          ),
          child: Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              PlaceWidget('wallet.coin_icon', args: {'width': 20.w, 'fallbackAsset': MallAssets.coinPayment}),
              AppSpace.xs.wBox,
              ValueListenableBuilder<Map<String, Object?>?>(
                valueListenable: PlaceValue.listenable<Map<String, Object?>>('wallet.balance', 'snapshot'),
                builder: (context, balance, _) {
                  return TextWidget(
                    ((balance?['coins'] as int?) ?? 0).toString(),
                    style: context.bodyMedium.w600.colorExt(
                      AppRole.textPrimary,
                    ),
                  );
                },
              ),
              const Spacer(flex: 1),
              Expanded(
                child: DimWhenHeld(
                  child: AppButton.solid(
                    title: StringManager.send.tr(),
                    height: 30.h,
                    isLoading: false,
                    padding: context.paddingOnly(start: AppSpace.xs, end: AppSpace.xs),
                    buttonColor: ColorManager.transparent,
                    borderColor: AppRole.actionInk,
                    style: context.bodyMedium.w600.colorExt(
                      AppRole.actionInk,
                    ),
                    onTap: () {
                      MallEntity? selected = di<MallBloc>().state.selectedItem;
                      if (!canSend(selected)) return;
                      customModalBottomSheet(
                        context,
                        radius: 0,
                        height: ScreenUtil().screenHeight,
                        child: MallSendSheet(
                          onSend: (sheetContext, user) async {
                            final approval = await Places.call('wallet.confirm_spend', {
                              'context': sheetContext,
                              'title': StringManager.send.tr(),
                              'price': parsePrice(selected?.price),
                              'itemName': '${selected?.name ?? ''} → ${user.name ?? ''}',
                            });
                            if (approval?['approved'] != true || !sheetContext.mounted) return;
                            di<MallSendBloc>().add(
                              SendItemEvent(
                                param: SendMallParam.to(selected?.id.toString() ?? '0', user),
                                context: sheetContext,
                                price: (approval?['price'] as int?),
                              ),
                            );
                          },
                        ),
                      );
                    },
                  ),
                ),
              ),
              AppSpace.xs.wBox,
              // a#91 (Sleem/Maryam's 2nd review): a fresh idempotency key is
              // minted per tap now — an unintentional double tap on this
              // single-purchase button would otherwise buy the item twice.
              // AppButton.solid already no-ops onTap while isLoading; this wires
              // that to the bloc's actual in-flight state instead of the
              // hardcoded `false` that was here before.
              Expanded(
                child: DimWhenHeld(
                  child: BlocBuilder<MallBuyBloc, MallBuyState>(
                    bloc: di<MallBuyBloc>(),
                    builder: (context, mallBuyState) {
                      final isSubmitting = mallBuyState is BuyLoadingState;
                      return AppButton.solid(
                        onTap: () async {
                          final current = di<MallBloc>().state.selectedItem;
                          if (!canBuy(current)) {
                            return;
                          }
                          await buyStoreItem(context, current!, widget.wareType);
                        },
                        height: 30.h,
                        padding: context.paddingOnly(start: AppSpace.xs, end: AppSpace.xs),
                        isLoading: isSubmitting,
                        title: MallStrings.purchase.tr(),
                        buttonColor: AppRole.accent,
                        borderColor: AppRole.primaryEdge,
                        style: context.bodyMedium.w600.colorExt(
                          AppRole.onAccent,
                        ),
                      );
                    },
                  ),
                ),
              ),
            ],
          ),
        ),
      ],
    );
  }
}

/// Greys out and disables the send / buy buttons while the selected value
/// is held by another user (#738), instead of a silent no-op tap.
class DimWhenHeld extends StatelessWidget {
  const DimWhenHeld({super.key, required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<MallBloc, GetDataMallStates>(
      bloc: di<MallBloc>(),
      buildWhen: (prev, curr) => prev.selectedItem != curr.selectedItem,
      builder: (context, state) {
        final selected = state.selectedItem;
        if (canSend(selected)) return child;
        // Dimmed, and a tap says why instead of doing nothing.
        return GestureDetector(
          behavior: HitTestBehavior.opaque,
          onTap:
              () => AppToast.success(context, StoreKinds.heldLabel(selected!, context) ?? ''),
          child: Opacity(opacity: .4, child: AbsorbPointer(child: child)),
        );
      },
    );
  }
}

/// The purchase of [selected] from the store: the wallet's confirmation first, then the kind's own purchase or the store's. The button of the
/// store's bar and the button of a preview both come here.
Future<void> buyStoreItem(BuildContext context, MallEntity selected, int wareType) async {
  final kind = StoreKinds.of(wareType);
  final approval = await Places.call('wallet.confirm_spend', {'context': context, 'title': MallStrings.purchase.tr(), 'price': parsePrice(selected.price), 'itemName': selected.name, 'preview': kind?.confirmPreview(selected) ??
        ImageViewWidget(
          url: selected.image ?? "",
          width: 90.w,
          height: 80.h,
          boxFit: BoxFit.contain,
        )});
  if (approval?['approved'] != true) return;
  if (kind != null && kind.hasOwnPurchase) {
    di<MallBuyBloc>().add(
      BuyKindItemEvent(
        wareType: kind.wareType,
        idItem: selected.id ?? '',
        price: (approval?['price'] as int?),
      ),
    );
  } else {
    di<MallBuyBloc>().add(
      BuyItemEvent(
        idItem: selected.id ?? "",
        price: (approval?['price'] as int?),
      ),
    );
  }
}
