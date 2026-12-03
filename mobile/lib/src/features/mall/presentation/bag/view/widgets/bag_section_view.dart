part of '../bag_page.dart';

/// The body of a tab a feature added to the bag: the items its section holds, drawn as plain rows.
class BagSectionView extends StatefulWidget {
  const BagSectionView({required this.slug, this.load = fetchBagSections, this.onTap, super.key});

  final String slug;
  final BagSectionItemTap? onTap;
  final Future<Map<String, List<BagSectionItem>>> Function() load;

  @override
  State<BagSectionView> createState() => _BagSectionViewState();
}

class _BagSectionViewState extends State<BagSectionView> {
  RequestState _state = RequestState.loading;
  List<BagSectionItem> _items = const [];

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final all = await widget.load();
      if (!mounted) return;
      final items = all[widget.slug] ?? const <BagSectionItem>[];
      setState(() {
        _items = items;
        _state = items.isEmpty ? RequestState.empty : RequestState.loaded;
      });
    } catch (_) {
      if (mounted) setState(() => _state = RequestState.error);
    }
  }

  @override
  Widget build(BuildContext context) {
    return AppAsyncView(
      isNeedLoadingWidget: true,
      reqState: _state,
      title: StringManager.noDataYet.tr(),
      subTitle: '',
      onTap: _load,
      child: RefreshIndicatorWidget(
        onRefresh: _load,
        child: ListView.builder(
          physics: const AlwaysScrollableScrollPhysics(),
          itemCount: _items.length,
          itemBuilder: (context, i) {
            final item = _items[i];
            final tap = widget.onTap == null ? null : () => widget.onTap!(context, item);
            final drawn = Places.entry(bagSectionRowPlace, widget.slug)?.get<BagSectionRowBuilder>('row')?.call(context, {
              'slug': widget.slug,
              'id': item.id,
              'name': item.name,
              'image': item.image,
              'expires_at': item.expiresAt,
              'item': item.raw,
              'onTap': tap,
            });
            return drawn ??
                AppListRow(
                  title: item.name,
                  subtitle: item.expiresAt,
                  chevron: tap != null,
                  onTap: tap,
                  leading: ImageViewWidget(url: item.image, width: 40.w, height: 40.h, boxFit: BoxFit.contain),
                );
          },
        ),
      ),
    );
  }
}
