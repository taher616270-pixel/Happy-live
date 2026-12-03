part of 'package:general/src/features/payment_gateways/presentation/charge_agency/view/component/details_charge_agency/view/details_charge_agency_screen.dart';

/// The day a record belongs to ('' when its time cannot be read): the key a history groups by.
String chargeDayKey(String time) {
  final d = DateTime.tryParse(time.trim());
  if (d == null) return '';
  final l = d.isUtc ? d.toLocal() : d;
  return '${l.year}-${l.month.toString().padLeft(2, '0')}-${l.day.toString().padLeft(2, '0')}';
}

/// The records a filter keeps (0 all, 1 users, 2 agencies), judged on the other side of each record; it works on what is loaded.
List<DetailsChargeAgencyModel> chargeFilterRecords(List<DetailsChargeAgencyModel> data, int filter, {required bool received}) {
  if (filter == 0) return data;
  return [
    for (final m in data)
      if (((received ? m.senderEntity?.type : m.receiverEntity?.type) == 'agency') == (filter == 2)) m,
  ];
}

class _TabBarViewBody extends StatelessWidget {
  const _TabBarViewBody({
    this.data,
    required this.scrollController,
    required this.type,
    required this.filter,
    required this.loadingMore,
  });

  final List<DetailsChargeAgencyModel>? data;
  final ScrollController scrollController;
  final bool type;
  final int filter;
  final bool loadingMore;

  String _dayTitle(String key) {
    if (key.isEmpty) return '';
    final now = DateTime.now();
    String k(DateTime d) => chargeDayKey(d.toIso8601String());
    if (key == k(now)) return ChargeAgencyStrings.today;
    if (key == k(now.subtract(const Duration(days: 1)))) return ChargeAgencyStrings.yesterday;
    final d = DateTime.tryParse(key);
    if (d == null) return key;
    try {
      return intl.DateFormat('d MMMM', AppLanguage.code).format(d);
    } catch (_) {
      // the language's date symbols are not loaded yet (the screen asks for them once): the plain date until they are
      return key;
    }
  }

  @override
  Widget build(BuildContext context) {
    final rows = chargeFilterRecords(data ?? const [], filter, received: type);
    final children = <Widget>[];
    String? day;
    var group = <Widget>[];
    void flush() {
      if (group.isEmpty) return;
      children.add(AppCard(child: Column(children: group)));
      group = <Widget>[];
    }

    for (final m in rows) {
      final key = chargeDayKey(m.time ?? '');
      if (key != day) {
        flush();
        day = key;
        if (key.isNotEmpty) {
          children.add(Padding(
            padding: EdgeInsets.only(top: AppSpace.sm.h, bottom: AppSpace.xs.h),
            child: TextWidget(_dayTitle(key), style: context.bodyMedium.w600.colorExt(AppRole.textSecondary)),
          ));
        }
      }
      if (group.isNotEmpty) group.add(const AppDivider());
      group.add(ChargeOperationRow(model: m, received: type));
    }
    flush();
    if (loadingMore) {
      children.add(Padding(
        padding: EdgeInsets.symmetric(vertical: AppSpace.md.h),
        child: const AppSkeleton(height: 64, radius: AppRadius.lg),
      ));
    }
    return RefreshIndicator(
      color: AppRole.primaryEdge,
      backgroundColor: ColorManager.scaffoldBg,
      onRefresh: () async {
        final bloc = di<GetChargeAgencyDetailsBloc>();
        if (type) {
          bloc.add(const ClearDataReceiverEvent());
          bloc.add(const GetChargeAgencyDetailsReceiverEvent());
        } else {
          bloc.add(const ClearDataSenderEvent());
          bloc.add(const GetChargeAgencyDetailsSenderEvent());
        }
      },
      child: rows.isEmpty
          ? ListView(
              controller: scrollController,
              physics: const AlwaysScrollableScrollPhysics(),
              children: [
                AppEmptyState(
                  title: ChargeAgencyStrings.noOperationsYet.tr(),
                  message: ChargeAgencyStrings.noDetailsReportsSubTitle.tr(),
                ),
              ],
            )
          : ListView(
              controller: scrollController,
              physics: const AlwaysScrollableScrollPhysics(),
              padding: EdgeInsets.all(AppSpace.lg.w),
              children: children,
            ),
    );
  }
}
