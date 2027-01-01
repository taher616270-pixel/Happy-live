import 'dart:async';

import 'package:general/src/features/vip/vip.dart';
import 'package:general/src/features/vip/domain/entity/vip_bag_item_entity.dart';
import 'package:general/src/features/vip/domain/use_case/send_vip_uc.dart';
import 'package:general/src/features/vip/presentation/center/vip_center_api.dart';
import 'package:general/src/features/vip/presentation/center/vip_center_cubit.dart';
import 'package:general/src/features/vip/presentation/center/vip_center_logic.dart';
import 'package:general/src/features/vip/presentation/center/vip_center_models.dart';
import 'package:general/src/features/vip/presentation/center/vip_panel.dart';
import 'package:general/src/features/vip/presentation/center/vip_reload.dart';
import 'package:general/src/features/vip/vip_idempotency_key.dart';
import 'package:general/src/features/vip/vip_parameters.dart';
import 'package:general/src/features/vip/vip_plural.dart';
import 'package:general/src/features/vip/vip_routes.dart';
import 'package:general/src/features/vip/vip_strings.dart';

/// The VIP bag: every VIP the user owns, one tile each with its length, in the same tile the store's bag uses. A level tab filters them; a tile
/// is picked and then used (or stopped) or sent as a gift to a person found by ID.
class VipBagScreen extends StatefulWidget {
  const VipBagScreen({super.key});

  @override
  State<VipBagScreen> createState() => _VipBagScreenState();
}

class _VipBagScreenState extends State<VipBagScreen> {
  int _tab = 0;
  int? _picked;
  bool _sending = false;
  ({VipBagItemEntity item, VipRecipient to})? _gifted;

  @override
  void initState() {
    super.initState();
    di<VipCenterBloc>().add(const GetVipBagEvent());
    if (di<VipCenterBloc>().state.requestState != RequestState.loaded) di<VipCenterBloc>().add(const GetVipCenterEvent(isLoading: false));
  }

  @override
  Widget build(BuildContext context) {
    return AppScaffold(
      showAppBar: false,
      backgroundColor: ColorManager.scaffoldBg,
      body: BlocListener<VipCenterBloc, VipStates>(
        bloc: di<VipCenterBloc>(),
        listenWhen: (a, b) => a.reqStateUseUnuse != b.reqStateUseUnuse && b.reqStateUseUnuse == RequestState.loaded,
        // using or stopping one changes the end of the others too: the bag is read again
        listener: (context, state) => di<VipCenterBloc>().add(const GetVipBagEvent()),
        child: BlocBuilder<VipCenterBloc, VipStates>(
          bloc: di<VipCenterBloc>(),
          builder: (context, state) {
            return Column(
              children: [
                _Header(title: VipStrings.vipBag.tr()),
                Expanded(child: _gifted != null ? _Sent(sent: _gifted!, left: VipCenterLogic.bagRows(state.vipBag).length, onDone: () => Navigator.pop(context), onBack: () => setState(() => _gifted = null)) : _content(context, state)),
              ],
            );
          },
        ),
      ),
    );
  }

  Widget _content(BuildContext context, VipStates state) {
    final List<int> levels = VipCenterLogic.bagLevels(state.vipBag);
    final int tab = _tab > levels.length ? 0 : _tab;
    final int? level = tab == 0 ? null : levels[tab - 1];
    final List<VipBagItemEntity> rows = VipCenterLogic.bagRows(state.vipBag, level: level);
    final VipBagItemEntity? picked = _pickedItem(rows);
    if (state.requestStateVipBag.isError) {
      return AppPullable(
        onRefresh: VipReload.bag,
        child: AppEmptyState(
          title: VipStrings.bagLoadFailed.tr(),
          message: VipStrings.bagLoadFailedSub.tr(),
          icon: Icons.cloud_off_outlined,
          circled: true,
          actionLabel: VipStrings.tryAgain.tr(),
          primaryAction: true,
          fullWidthAction: true,
          onAction: () => di<VipCenterBloc>().add(const GetVipBagEvent()),
        ),
      );
    }
    return AppAsyncView(
      reqState: state.requestStateVipBag,
      title: VipStrings.bagLoadFailed.tr(),
      subTitle: VipStrings.bagLoadFailedSub.tr(),
      onTap: () => di<VipCenterBloc>().add(const GetVipBagEvent()),
      onRefresh: VipReload.bag,
      childEmpty: const _Empty(),
      child: VipCenterLogic.bagRows(state.vipBag).isEmpty
          ? AppPullable(onRefresh: VipReload.bag, child: const _Empty())
          : Column(
              children: [
                SizedBox(
                  height: 44.h,
                  child: DefaultTabController(
                    key: ValueKey(levels.length),
                    length: levels.length + 1,
                    initialIndex: tab,
                    child: AppTabBar(
                      isScrollable: true,
                      labels: [VipStrings.bagAll.tr(), for (final l in levels) VipStrings.vipLevelName.tr(namedArgs: {'level': '$l'})],
                      onTap: (i) => setState(() {
                        _tab = i;
                        _picked = null;
                      }),
                    ),
                  ),
                ),
                Padding(
                  padding: EdgeInsetsDirectional.only(start: AppSpace.lg.w, top: AppSpace.xs.h, bottom: AppSpace.xs.h),
                  child: Align(
                    alignment: AlignmentDirectional.centerStart,
                    child: Text(
                      VipStrings.youHaveItems.tr(namedArgs: {'count': '${VipCenterLogic.bagRows(state.vipBag).length}'}),
                      style: context.bodySmall.size(13).colorExt(AppRole.textSecondary),
                    ),
                  ),
                ),
                Expanded(
                  child: GridView.builder(
                    padding: EdgeInsets.symmetric(horizontal: AppSpace.sm.w),
                    gridDelegate: SliverGridDelegateWithFixedCrossAxisCount(crossAxisCount: 2, mainAxisExtent: 232.h),
                    itemCount: rows.length,
                    itemBuilder: (context, i) => _tile(context, rows[i], picked),
                  ),
                ),
                _Actions(
                  item: picked,
                  sending: _sending,
                  onUse: picked == null ? null : () => _use(context, picked),
                  onGift: picked == null || !VipCenterLogic.canGive(picked) ? null : () => _gift(context, picked),
                ),
              ],
            ),
    );
  }

  VipBagItemEntity? _pickedItem(List<VipBagItemEntity> rows) {
    for (final r in rows) {
      if (r.targetId == _picked) return r;
    }
    return null;
  }

  Widget _tile(BuildContext context, VipBagItemEntity item, VipBagItemEntity? picked) {
    final int? left = item.state == VipBagItemEntity.stateBag ? null : VipCenterLogic.daysLeft(item);
    final String subtitle = switch (item.state) {
      VipBagItemEntity.stateBag => VipStrings.startsOnFirstUse.tr(namedArgs: {'days': vipDays(item.totalDays)}),
      _ => item.totalDays > 0 && left != null
          ? vipDaysLeftOf(left, item.totalDays)
          : (left == null ? '' : vipDaysLeftOnly(left)),
    };
    return AppItemTile(
      image: VipEmblem(url: item.vip?.img ?? '', onField: true),
      imageBackdrop: true,
      title: item.vip?.name ?? '',
      subtitle: subtitle,
      selected: picked?.targetId == item.targetId,
      mark: switch (item.state) {
        VipBagItemEntity.stateActive => VipStrings.inUse.tr(),
        VipBagItemEntity.statePaused => VipStrings.paused.tr(),
        _ => null,
      },
      preview: Icon(Icons.visibility_outlined, size: 20.r),
      onPreview: () => AppImageViewer.show(context, url: item.vip?.img ?? ''),
      onTap: () => setState(() => _picked = item.targetId),
    );
  }

  void _use(BuildContext context, VipBagItemEntity item) {
    di<VipCenterBloc>().add(UseAndUnuseVipEvent(
      type: item.state == VipBagItemEntity.stateActive ? '0' : '1',
      targetId: '${item.targetId}',
      context: context,
    ));
  }

  Future<void> _gift(BuildContext context, VipBagItemEntity item) async {
    final _SheetAnswer? answer = await showAppBottomSheet<_SheetAnswer>(
      context,
      child: _GiftSheet(item: item, api: di<VipCenterApi>()),
    );
    if (answer == null || !context.mounted) return;
    if (answer.useNow) {
      _use(context, item);
      return;
    }
    final VipRecipient to = answer.recipient!;
    final bool yes = await AppDialog.open<bool>(
          context: context,
          builder: (_) => _ConfirmGift(item: item, to: to),
        ) ??
        false;
    if (!yes || !context.mounted) return;
    setState(() => _sending = true);
    final result = await di<SendVipUc>()(BuyVipParameter(type: '0', toUserId: '${to.userId}', vipId: '${item.targetId}', idempotencyKey: VipIdempotencyKey.generate()));
    if (!mounted) return;
    setState(() => _sending = false);
    result.fold(
      (left) => AppToast.error(context, NetworkExceptions.getErrorMessage(left)),
      (_) {
        di<VipCenterBloc>().add(const GetVipBagEvent());
        di<VipCenterCubit>().loadGifts();
        setState(() {
          _picked = null;
          _gifted = (item: item, to: to);
        });
      },
    );
  }
}

class _Header extends StatelessWidget {
  const _Header({required this.title});

  final String title;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsets.only(top: MediaQuery.paddingOf(context).top + AppSpace.sm.h, left: AppSpace.sm.w, right: AppSpace.sm.w),
      child: SizedBox(
        width: double.infinity,
        height: 44.h,
        child: Stack(
          alignment: Alignment.center,
          children: [
            Text(title, style: context.bodyLarge.size(20).w700.colorExt(AppRole.textPrimary)),
            PositionedDirectional(
              start: 0,
              child: AppIconButton(semanticLabel: VipStrings.back.tr(), onPressed: () => Navigator.maybePop(context), icon: Icons.arrow_back_ios, size: 20, color: AppRole.textPrimary),
            ),
          ],
        ),
      ),
    );
  }
}

class _Actions extends StatelessWidget {
  const _Actions({required this.item, required this.sending, required this.onUse, required this.onGift});

  final VipBagItemEntity? item;
  final bool sending;
  final VoidCallback? onUse;
  final VoidCallback? onGift;

  @override
  Widget build(BuildContext context) {
    final bool running = item?.state == VipBagItemEntity.stateActive;
    return Padding(
      padding: EdgeInsets.fromLTRB(AppSpace.lg.w, AppSpace.sm.h, AppSpace.lg.w, AppSpace.lg.h + MediaQuery.paddingOf(context).bottom),
      child: Row(children: [
        Expanded(
          child: AppButton(
            label: VipStrings.sendAsGift.tr(),
            variant: AppButtonVariant.secondary,
            leading: const Icon(Icons.card_giftcard_rounded),
            isLoading: sending,
            onPressed: sending ? null : onGift,
          ),
        ),
        SizedBox(width: AppSpace.md.w),
        Expanded(child: AppButton(label: (running ? VipStrings.unUse : VipStrings.use).tr(), onPressed: sending ? null : onUse)),
      ]),
    );
  }
}

class _Empty extends StatelessWidget {
  const _Empty();

  @override
  Widget build(BuildContext context) {
    return Center(
      child: Padding(
        padding: EdgeInsets.symmetric(horizontal: AppSpace.xl.w),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            AppEmptyState(title: VipStrings.bagIsEmpty.tr(), message: VipStrings.bagIsEmptySub.tr(), icon: Icons.shopping_bag_outlined, circled: true),
            SizedBox(height: AppSpace.lg.h),
            AppButton(label: VipStrings.goToStore.tr(), leading: const Icon(Icons.storefront_outlined), onPressed: () => Navigator.pushReplacementNamed(context, VipRoutes.storeScreen)),
            AppButton(label: VipStrings.backToCenter.tr(), variant: AppButtonVariant.ghost, onPressed: () => Navigator.maybePop(context)),
          ],
        ),
      ),
    );
  }
}

class _SheetAnswer {
  const _SheetAnswer.useNow()
      : useNow = true,
        recipient = null;
  const _SheetAnswer.send(VipRecipient this.recipient) : useNow = false;

  final bool useNow;
  final VipRecipient? recipient;
}

/// The sheet of one VIP in the bag: use it now, or find a person by their ID and send it to them. The look-up runs when the typing stops.
class _GiftSheet extends StatefulWidget {
  const _GiftSheet({required this.item, required this.api});

  final VipBagItemEntity item;
  final VipCenterApi api;

  @override
  State<_GiftSheet> createState() => _GiftSheetState();
}

class _GiftSheetState extends State<_GiftSheet> {
  final TextEditingController _controller = TextEditingController();
  Timer? _wait;
  AppRecipientLookup _lookup = AppRecipientLookup.idle;
  VipRecipient? _found;
  int _asked = 0;

  @override
  void dispose() {
    _wait?.cancel();
    _controller.dispose();
    super.dispose();
  }

  void _typed(String text) {
    _wait?.cancel();
    final String number = text.trim();
    setState(() {
      _found = null;
      _lookup = number.isEmpty ? AppRecipientLookup.idle : AppRecipientLookup.searching;
    });
    if (number.isEmpty) return;
    _wait = Timer(const Duration(milliseconds: 400), () => _find(number));
  }

  Future<void> _find(String number) async {
    final int mine = ++_asked;
    final result = await widget.api.recipient(number);
    if (!mounted || mine != _asked) return;
    setState(() {
      result.fold(
        (_) {
          _found = null;
          _lookup = AppRecipientLookup.notFound;
        },
        (who) {
          _found = who;
          _lookup = AppRecipientLookup.found;
        },
      );
    });
  }

  @override
  Widget build(BuildContext context) {
    final item = widget.item;
    return SingleChildScrollView(
      child: AppRecipientSheet(
        thumb: VipEmblem(url: item.vip?.img ?? ''),
        title: item.vip?.name ?? '',
        chip: vipDays(item.totalDays),
        primaryLabel: VipStrings.useNow.tr(),
        primaryHint: VipStrings.itsDaysStartNow.tr(namedArgs: {'days': vipDays(item.totalDays)}),
        dividerLabel: VipStrings.orSendAsGift.tr(),
        fieldLabel: VipStrings.recipientId.tr(),
        controller: _controller,
        onChanged: _typed,
        lookup: _lookup,
        recipientName: _found?.name,
        recipientId: _found == null ? null : Text('ID ${_found!.number}', style: context.bodySmall.size(12).colorExt(AppRole.textSecondary)),
        recipientImage: _found?.img ?? '',
        notFoundText: VipStrings.noUserWithId.tr(),
        sendLabel: VipStrings.sendGift.tr(),
        sendLeading: const Icon(Icons.card_giftcard_rounded),
        onPrimary: () => Navigator.pop(context, const _SheetAnswer.useNow()),
        onSend: _found == null ? null : () => Navigator.pop(context, _SheetAnswer.send(_found!)),
      ),
    );
  }
}

class _ConfirmGift extends StatelessWidget {
  const _ConfirmGift({required this.item, required this.to});

  final VipBagItemEntity item;
  final VipRecipient to;

  @override
  Widget build(BuildContext context) {
    return AppDialog(
      title: VipStrings.confirmTheGift.tr(),
      body: '',
      primaryLabel: VipStrings.confirmAndSend.tr(),
      primaryLeading: const Icon(Icons.card_giftcard_rounded),
      onPrimary: () => Navigator.pop(context, true),
      secondaryLabel: VipStrings.back.tr(),
      onSecondary: () => Navigator.pop(context, false),
      content: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          _GiftCard(child: _ProductRow(vip: item.vip, days: item.totalDays)),
          SizedBox(height: AppSpace.xs.h),
          Text(VipStrings.giftTo.tr(), style: context.bodySmall.size(13).colorExt(AppRole.textSecondary)),
          SizedBox(height: AppSpace.xs.h),
          _GiftCard(child: AppUserRow(name: to.name, image: to.img, id: Text('ID ${to.number}', style: context.bodySmall.size(12).colorExt(AppRole.textSecondary)))),
          SizedBox(height: AppSpace.sm.h),
          Row(children: [
            Icon(Icons.info_outline_rounded, size: 16.r, color: AppRole.textSecondary),
            SizedBox(width: AppSpace.xs.w),
            Expanded(child: Text(VipStrings.giftCannotBeTakenBack.tr(), style: context.bodySmall.size(12).colorExt(AppRole.textSecondary))),
          ]),
        ],
      ),
    );
  }
}

/// A framed field behind a row of the gift confirmation (the VIP, the person), so the two read as cards.
class _GiftCard extends StatelessWidget {
  const _GiftCard({required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) {
    return DecoratedBox(
      decoration: BoxDecoration(color: AppRole.surfaceSunken, borderRadius: BorderRadius.circular(AppRadius.md.r)),
      child: Padding(padding: EdgeInsets.symmetric(horizontal: AppSpace.sm.w, vertical: AppSpace.xs.h), child: child),
    );
  }
}

/// The VIP being gifted, as the bag shows it: its own emblem (the stand-in mark when it has no picture) and its name with its length.
class _ProductRow extends StatelessWidget {
  const _ProductRow({required this.vip, required this.days});

  final VipEntity? vip;
  final int days;

  @override
  Widget build(BuildContext context) {
    return Row(
      children: [
        SizedBox(width: AppSize.avatarMd.w, height: AppSize.avatarMd.w, child: VipEmblem(url: vip?.img ?? '', size: AppSize.avatarMd.w, onField: true)),
        SizedBox(width: AppSpace.sm.w),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            mainAxisSize: MainAxisSize.min,
            children: [
              Text(vip?.name ?? '', maxLines: 1, overflow: TextOverflow.ellipsis, style: context.bodyMedium.size(15).w600.colorExt(AppRole.textPrimary)),
              Text(vipDays(days), style: context.bodySmall.size(12).colorExt(AppRole.textSecondary)),
            ],
          ),
        ),
      ],
    );
  }
}

/// What the user sees once the gift is on its way.
class _Sent extends StatelessWidget {
  const _Sent({required this.sent, required this.left, required this.onDone, required this.onBack});

  final ({VipBagItemEntity item, VipRecipient to}) sent;
  final int left;
  final VoidCallback onDone;
  final VoidCallback onBack;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsets.symmetric(horizontal: AppSpace.xl.w),
      child: Column(
        mainAxisAlignment: MainAxisAlignment.center,
        children: [
          Container(
            width: 96.r,
            height: 96.r,
            decoration: BoxDecoration(shape: BoxShape.circle, color: AppRole.success),
            child: Icon(Icons.check_rounded, size: 52.r, color: ColorManager.readableInk(AppRole.onDark, [AppRole.success])),
          ),
          SizedBox(height: AppSpace.lg.h),
          Text(VipStrings.giftSent.tr(), style: context.bodyLarge.size(24).w800.colorExt(AppRole.textPrimary)),
          SizedBox(height: AppSpace.xs.h),
          _GiftCard(child: _ProductRow(vip: sent.item.vip, days: sent.item.totalDays)),
          SizedBox(height: AppSpace.sm.h),
          Text(
            VipStrings.giftReached.tr(namedArgs: {'vip': sent.item.vip?.name ?? '', 'days': vipDays(sent.item.totalDays), 'name': sent.to.name}),
            textAlign: TextAlign.center,
            style: context.bodyMedium.size(14).colorExt(AppRole.textSecondary),
          ),
          SizedBox(height: AppSpace.lg.h),
          Text(VipStrings.itemsLeftInBag.tr(namedArgs: {'count': '$left'}), style: context.bodySmall.size(13).colorExt(AppRole.textSecondary)),
          SizedBox(height: AppSpace.lg.h),
          AppButton(label: VipStrings.done.tr(), onPressed: onDone),
          AppButton(label: VipStrings.backToBag.tr(), variant: AppButtonVariant.ghost, onPressed: onBack),
        ],
      ),
    );
  }
}
