part of '../mall_page.dart';

class MallProductItem extends StatefulWidget {
  final MallEntity data;
  final MallOrBagType tabType;
  final int wareType;
  final bool isLoading;
  final bool isSelected;
  const MallProductItem({
    super.key,
    required this.data,
    required this.tabType,
    required this.wareType,
    this.isLoading = false,
    this.isSelected = false,
  });

  @override
  State<MallProductItem> createState() => _MallProductItemState();
}

class _MallProductItemState extends State<MallProductItem> {
  double? _downloadProgress;

  @override
  Widget build(BuildContext context) {
    final kind = StoreKinds.of(widget.wareType);
    // a kind whose feature draws its own cell (not the picture and the name)
    final own = kind?.cell(
      context,
      widget.data,
      preview: () => kind.previewTap(context, widget.data, widget.tabType),
    );
    return Opacity(
      opacity: (own?.dimmed ?? false) ? .45 : 1,
      child: Container(
        margin: context.paddingSymmetric(vertical: AppSpace.xs, horizontal: AppSpace.xs),
        decoration: BoxDecoration(
          border: Border.all(
            color: widget.isSelected ? AppRole.focusRing : ColorManager.transparent,
            width: 2,
          ),
          borderRadius: AppRadius.lg.radius,
          color: AppRole.surface,
        ),
        child: Stack(
          children: [
            Padding(
              padding: context.paddingAll(AppSpace.sm),
              child: Column(
                mainAxisAlignment: MainAxisAlignment.start,
                children: [
                  Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      if (own != null)
                        Expanded(
                          child: Text(
                            own.topLine,
                            maxLines: 3,
                            overflow: TextOverflow.ellipsis,
                            style: AppText.micro(context, color: AppRole.textSecondary),
                          ),
                        )
                      else
                        TextWidget(
                          daysOfAWare((widget.data).expire ?? 0),
                          isTranslate: false,
                          style: AppText.micro(context, color: AppRole.textSecondary),
                        ),
                      // the VIP level the purchase needs, on the card's top line so the picture, the name and the price keep their places
                      if (widget.data.vipLevel > 0)
                        Flexible(
                          child: FittedBox(
                            fit: BoxFit.scaleDown,
                            child: StoreVipBadge(vipLevel: widget.data.vipLevel),
                          ),
                        ),
                      // A kind with its own cell has no animation file to try on.
                      if (own == null)
                        GestureDetector(
                          onTap: () => _handleItemView(context, widget.data),
                          child: Image.asset(
                            MallAssets.playCircle,
                            width: 25,
                          ),
                        )
                      else
                        SizedBox(height: AppSpace.xxl.h),
                    ],
                  ),
                  if (own != null)
                    Expanded(child: Center(child: own.center))
                  else ...[
                    ImageViewWidget(
                      url: widget.data.image ?? '',
                      width: 100.w,
                      height: 100.h,
                      boxFit: BoxFit.contain,
                    ),
                    FittedBox(
                      child: Text(
                        (widget.data).name ?? "",
                        style: AppText.title(context, color: AppRole.textSecondary),
                      ),
                    ),
                  ],
                  if (widget.data.hasPrice)
                  Row(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      PlaceWidget('wallet.coin_icon', args: {'width': 23, 'height': 23, 'fallbackAsset': MallAssets.coinPayment}),
                      TextWidget(
                        (widget.data).price.toString(),
                        style: AppText.title(context),
                      ),
                    ],
                  ),
                ],
              ),
            ),
            if (_downloadProgress != null)
              Container(
                decoration: BoxDecoration(
                  color: AppRole.shadow(0.45),
                  borderRadius: AppRadius.lg.radius,
                ),
              ),
            if (_downloadProgress != null)
              Positioned.fill(
                child: Center(
                  child: Padding(
                    padding: EdgeInsets.symmetric(horizontal: AppSpace.xl.w),
                    child: AppProgress.linear(
                      value: _downloadProgress ?? 0,
                      color: AppRole.onDark,
                    ),
                  ),
                ),
              ),
          ],
        ),
      ),
    );
  }

  Future<void> _handleItemView(BuildContext context, MallEntity data) async {
    if (_downloadProgress != null) return; // Already downloading

    // A kind of a feature (a backdrop, a seat shape) has no animation file to fetch: its preview is the scene with the item on it.
    final sceneKind = sceneKindOf(widget.wareType);
    if (widget.tabType == MallOrBagType.kind && sceneKind != null) {
      await showStoreLookPreview(
        context,
        item: data,
        kind: sceneKind,
        onBuy: () {
          if (!context.mounted) return;
          di<MallBloc>().add(SelectMallItemEvent(selectedItem: data));
          buyStoreItem(context, data, widget.wareType);
        },
      );
      return;
    }

    // Check cache
    final itemUrl = data.svg ?? '';
    final cachedFile = await cachedAsset(itemUrl, imageType: data.imageType);

    if (cachedFile == null) {
      setState(() {
        _downloadProgress = 0.0;
      });

      await ensureAsset(
        itemUrl,
        imageType: data.imageType,
        onProgress: (progress) {
          if (mounted) setState(() => _downloadProgress = progress);
        },
      );

      if (!mounted) return;
      setState(() {
        _downloadProgress = null;
      });
      TestItemsController.instance.onMallCardTap(
        context,
        TestMallBagParam(
          image: widget.data.image,
          svg: widget.data.svg,
          type: widget.data.imageType,
          name: widget.data.name,
        ),
        widget.tabType,
      );
      return; // Don't select immediately after download, let user tap again or auto-select? User asked to "start to caching it and show progress", implies not selecting yet.
    }
    TestItemsController.instance.onMallCardTap(
      context,
      TestMallBagParam(
        image: widget.data.image,
        svg: widget.data.svg,
        type: widget.data.imageType,
        name: widget.data.name,
      ),
      widget.tabType,
    );
  }
}
