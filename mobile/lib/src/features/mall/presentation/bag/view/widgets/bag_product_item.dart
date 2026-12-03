part of '../bag_page.dart';

class BagProductItem extends StatefulWidget {
  final MyBagEntity data;
  final MallOrBagType tabType;
  final bool isLoading;

  const BagProductItem({
    required this.data,
    required this.tabType,
    this.isLoading = false,
    super.key,
  });

  @override
  State<BagProductItem> createState() => BagProductItemState();
}

class BagProductItemState extends State<BagProductItem> {
  final ValueNotifier<double?> downloadProgress = ValueNotifier(null);

  Future<void> prepareAndOpenItem(
    BuildContext context,
    MyBagEntity data, {
    bool isShowTestScreen = true,
  }) async {
    if (downloadProgress.value != null) return;

    final itemUrl = data.svg ?? '';
    final cachedFile = await cachedAsset(itemUrl, imageType: data.imageType);

    if (cachedFile == null) {
      downloadProgress.value = 0.0;

      final downloadFuture = ensureAsset(
        itemUrl,
        imageType: data.imageType,
        onProgress: (progress) => downloadProgress.value = progress,
      );

      await downloadFuture;
      downloadProgress.value = null;

      if (isShowTestScreen) {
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
      return;
    }

    if (isShowTestScreen) {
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

  @override
  void dispose() {
    downloadProgress.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<MyBagBloc, MyBagState>(
      bloc: di<MyBagBloc>(),
      buildWhen:
          (prev, curr) => [
            for (final tab in StoreTab.values) ...[
              prev.selectedFor(tab) != curr.selectedFor(tab),
              prev.isClearedFor(tab) != curr.isClearedFor(tab),
            ],
          ].contains(true),
      builder: (context, state) {
        final tab = StoreTab.of(widget.tabType);
        return ValueListenableBuilder<double?>(
          valueListenable: downloadProgress,
          builder:
              (context, progress, child) => AppItemTile(
                image: ImageViewWidget(
                  url: widget.data.image ?? '',
                  width: 100.w,
                  height: 110.h,
                  boxFit: BoxFit.contain,
                ),
                title: widget.data.name ?? '',
                subtitle: bagDurationLabel(widget.data),
                selected:
                    state.selectedFor(tab)?.id == widget.data.id &&
                    !state.isClearedFor(tab),
                preview: Image.asset(MallAssets.playCircle, width: 20),
                onPreview: () => prepareAndOpenItem(context, widget.data),
                loadingProgress: progress,
                onTap: () {
                  di<MyBagBloc>().add(
                    SelectBagItemEvent(
                      selectedItem: widget.data,
                      type: tab.bagSelectIndex,
                    ),
                  );
                },
              ),
        );
      },
    );
  }
}
