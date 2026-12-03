import 'package:flutter/services.dart' show Clipboard, ClipboardData;
import 'package:general/src/core/index.dart';
import 'package:general/src/features/payment_gateways/charge_agency.dart';
import 'package:general/src/features/payment_gateways/charge_agency_strings.dart';
import 'package:general/src/features/payment_gateways/presentation/charge_agency/agency_payment_methods_section.dart';
import 'package:general/src/features/payment_gateways/presentation/charge_agency/open_agency_owner_chat.dart';

/// A shipping agency's profile: cards on an ordinary page (no cover, no sliver), the Chat bar fixed under them. A card with nothing to show is
/// not drawn; what a visitor is sent is the image, name, id, description and owner (the owner sees the phone, link, payments and countries too).
/// The page is as long as its content: a short one does not scroll.
class ShowShippingAgency extends StatelessWidget {
  final ChargeAgencyInfoEntity? agencyData;
  final bool isProfile;
  final int? id;

  const ShowShippingAgency({
    super.key,
    this.agencyData,
    this.id,
    required this.isProfile,
  });

  void _retry() => di<GetChargeAgencyBloc>().add(GetChargeAgencyEvent(agencyId: id, isFirstLoading: true));

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<GetChargeAgencyBloc, GetChargeAgencyStates>(
      bloc: di<GetChargeAgencyBloc>(),
      buildWhen: (prev, curr) => prev.requestState != curr.requestState || prev.data != curr.data,
      builder: (context, state) {
        final fromBloc = isProfile && agencyData == null;
        final agency = fromBloc ? state.data : agencyData;
        final loading = fromBloc && (state.requestState == RequestState.loading || state.requestState == RequestState.idle) && agency == null;
        final failed = fromBloc && agency == null && !loading;
        return AppScaffold(
          title: (agency?.name ?? '').isEmpty ? ChargeAgencyStrings.chargeAgency.tr() : agency!.name!,
          backgroundColor: ColorManager.scaffoldBg,
          bottomNavigationBar: (loading || failed || agency == null) ? null : _ChatBar(owner: agency.owner),
          body: loading
              ? const _AgencySkeleton()
              : failed
                  ? AppErrorView(onRetry: _retry)
                  : _AgencyList(agency: agency!),
        );
      },
    );
  }
}

bool _hasOwner(OwnerEntity? owner) => (owner?.id ?? 0) > 0;

class _AgencyList extends StatelessWidget {
  const _AgencyList({required this.agency});

  final ChargeAgencyInfoEntity agency;

  @override
  Widget build(BuildContext context) {
    final about = (agency.contents ?? '').trim();
    final notice = (agency.notice ?? '').trim();
    final phone = (agency.phone ?? '').trim();
    final url = (agency.url ?? '').trim();
    final https = Uri.tryParse(url)?.scheme.toLowerCase() == 'https';
    final cards = <Widget>[
      _HeaderCard(agency: agency),
      if (about.isNotEmpty || notice.isNotEmpty)
        _TitledCard(
          title: ChargeAgencyStrings.aboutAgency,
          child: AppExpandableText.plain(
            [about, if (notice.isNotEmpty && notice != about) notice].where((t) => t.isNotEmpty).join('\n\n'),
            moreLabel: StringManager.more.tr(),
            lessLabel: StringManager.showLess.tr(),
            maxLines: 4,
            style: context.bodyMedium.colorExt(AppRole.textSecondary),
          ),
        ),
      if (agency.paymentMethods.isNotEmpty)
        _TitledCard(
          title: ChargeAgencyStrings.paymentMethodsOfAgent,
          child: AgencyPaymentMethodsView(methods: agency.paymentMethods, showTitle: false),
        ),
      if (phone.isNotEmpty || (url.isNotEmpty && https))
        AppCard(
          child: Column(
            children: [
              if (phone.isNotEmpty)
                AppListRow(
                  icon: Icons.phone_outlined,
                  title: ChargeAgencyStrings.phoneNumber.tr(),
                  chevron: false,
                  // a number reads left to right and sits at the end of the row in either direction
                  trailing: Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Directionality(
                        textDirection: TextDirection.ltr,
                        child: TextWidget(phone, style: context.bodyMedium.colorExt(AppRole.textSecondary)),
                      ),
                      _CopyIcon(text: phone),
                    ],
                  ),
                ),
              if (url.isNotEmpty && https)
                AppListRow(
                  icon: Icons.public,
                  title: ChargeAgencyStrings.website.tr(),
                  subtitle: Uri.tryParse(url)?.host ?? url,
                  onTap: () => Methods.openUrl(url),
                ),
            ],
          ),
        ),
      _OwnerCard(owner: agency.owner),
      if (_hasOwner(agency.owner) && agency.owner!.id != MyDataModel.getInstance().id) const _HowToChargeCard(),
    ];
    return ListView.separated(
      padding: EdgeInsets.fromLTRB(AppSpace.lg.w, AppSpace.lg.h, AppSpace.lg.w, AppSpace.lg.h),
      itemCount: cards.length,
      separatorBuilder: (_, __) => AppSpace.md.hBox,
      itemBuilder: (_, i) => cards[i],
    );
  }
}

class _HeaderCard extends StatelessWidget {
  const _HeaderCard({required this.agency});

  final ChargeAgencyInfoEntity agency;

  static const double _band = 64;
  static const double _avatar = 88;

  @override
  Widget build(BuildContext context) {
    final name = agency.name ?? '';
    // the avatar overlaps the band by half: it is placed (not translated) so the card is as tall as what it holds, and the card does not clip it
    final radius = BorderRadius.circular(AppRadius.lg.r);
    return DecoratedBox(
      decoration: ColorManager.cardDecoration(borderRadius: radius, border: Border.all(color: AppRole.border)),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Stack(
            clipBehavior: Clip.none,
            alignment: Alignment.topCenter,
            children: [
              ClipRRect(
                borderRadius: BorderRadius.vertical(top: radius.topLeft),
                child: Container(
                  height: _band.h,
                  width: double.infinity,
                  decoration: BoxDecoration(
                    gradient: LinearGradient(
                      begin: Alignment.topCenter,
                      end: Alignment.bottomCenter,
                      colors: [AppRole.accentSoft, AppRole.accentSoft.withValues(alpha: 0)],
                    ),
                  ),
                ),
              ),
              PositionedDirectional(
                bottom: -(_avatar / 2).h,
                child: EntityImage(image: EndPoints.getImage(agency.img ?? ''), name: name, size: _avatar.w, border: Border.all(color: AppRole.surface, width: 4)),
              ),
            ],
          ),
          SizedBox(height: (_avatar / 2).h + AppSpace.sm.h),
          Padding(
            padding: EdgeInsets.only(left: AppSpace.lg.w, right: AppSpace.lg.w, bottom: AppSpace.lg.h),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                TextWidget(
                  name,
                  style: context.titleLarge.w700.colorExt(AppRole.textPrimary),
                  textAlign: TextAlign.center,
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                ),
                if (agency.id != null && agency.id! > 0) ...[
                  AppSpace.xs.hBox,
                  PublicIdView(
                    value: '${agency.id}',
                    copyable: true,
                    plainColor: AppRole.textSecondary,
                    textStyle: context.bodyMedium,
                  ),
                ],
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class _TitledCard extends StatelessWidget {
  const _TitledCard({required this.title, required this.child});

  final String title;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    return AppCard(
      padding: EdgeInsets.all(AppSpace.lg.w),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          TextWidget(title.tr(), style: context.titleMedium.w600.colorExt(AppRole.textPrimary)),
          AppSpace.sm.hBox,
          child,
        ],
      ),
    );
  }
}

class _OwnerCard extends StatelessWidget {
  const _OwnerCard({required this.owner});

  final OwnerEntity? owner;

  @override
  Widget build(BuildContext context) {
    final id = owner?.id ?? 0;
    if (id <= 0) {
      return _TitledCard(
        title: ChargeAgencyStrings.agencyOwner,
        child: TextWidget(ChargeAgencyStrings.noOwnerYet.tr(), style: context.bodyMedium.colorExt(AppRole.textSecondary)),
      );
    }
    return AppCard(
      child: AppListRow(
        title: owner?.name ?? '',
        subtitle: (owner?.uid ?? '').isEmpty ? null : 'UID: ${owner!.uid}',
        leading: UserImage(
          image: EndPoints.getImage(owner?.image ?? ''),
          displayName: owner?.name ?? '',
          imageSize: 48.w,
        ),
        onTap: () => Methods().userProfileNavigator(context: context, userId: '$id'),
      ),
    );
  }
}

class _CopyIcon extends StatelessWidget {
  const _CopyIcon({required this.text});

  final String text;

  @override
  Widget build(BuildContext context) {
    return AppIconButton(
      icon: Icons.copy,
      semanticLabel: ChargeAgencyStrings.copy.tr(),
      onPressed: () {
        Clipboard.setData(ClipboardData(text: text));
        AppToast.success(context, StringManager.theTextHasBeenCopied.tr());
      },
    );
  }
}

/// Chat with the agency's owner (`owner.id`, users.id): fixed under the page; off, with the reason for a screen reader, while there is no owner.
class _ChatBar extends StatelessWidget {
  const _ChatBar({required this.owner});

  final OwnerEntity? owner;

  @override
  Widget build(BuildContext context) {
    final id = owner?.id ?? 0;
    final hasOwner = id > 0;
    return DecoratedBox(
      decoration: BoxDecoration(
        color: AppRole.surface,
        border: Border(top: BorderSide(color: AppRole.border)),
      ),
      child: SafeArea(
        top: false,
        child: Padding(
          padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w, vertical: AppSpace.md.h),
          child: Semantics(
            label: hasOwner ? null : ChargeAgencyStrings.noOwnerYet.tr(),
            child: AppButton(
              label: ChargeAgencyStrings.chatContact,
              leading: const Icon(Icons.chat_bubble_outline),
              onPressed: hasOwner
                  ? () => openAgencyOwnerChat(context, ownerId: id, name: owner?.name, image: owner?.image)
                  : null,
            ),
          ),
        ),
      ),
    );
  }
}

class _AgencySkeleton extends StatelessWidget {
  const _AgencySkeleton();

  @override
  Widget build(BuildContext context) {
    return ListView(
      physics: const NeverScrollableScrollPhysics(),
      padding: EdgeInsets.all(AppSpace.lg.w),
      children: [
        AppCard(
          padding: EdgeInsets.all(AppSpace.lg.w),
          child: Column(
            children: [
              const AppSkeleton.circle(size: 88),
              AppSpace.md.hBox,
              const AppSkeleton(width: 160, height: 20),
              AppSpace.sm.hBox,
              const AppSkeleton(width: 100, height: 14),
            ],
          ),
        ),
        AppSpace.md.hBox,
        AppCard(
          padding: EdgeInsets.all(AppSpace.lg.w),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              const AppSkeleton(width: 120, height: 16),
              AppSpace.sm.hBox,
              const AppSkeleton(height: 14),
              AppSpace.xs.hBox,
              const AppSkeleton(width: 200, height: 14),
            ],
          ),
        ),
      ],
    );
  }
}

/// Three numbered steps of how a coin purchase from this agency goes; drawn only for a visitor of an agency that has an owner.
class _HowToChargeCard extends StatelessWidget {
  const _HowToChargeCard();

  static const _steps = [ChargeAgencyStrings.chargeStep1, ChargeAgencyStrings.chargeStep2, ChargeAgencyStrings.chargeStep3];

  @override
  Widget build(BuildContext context) {
    return _TitledCard(
      title: ChargeAgencyStrings.howToCharge,
      child: Column(
        children: [
          for (var i = 0; i < _steps.length; i++) ...[
            if (i > 0) AppSpace.md.hBox,
            MergeSemantics(
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Container(
                    width: 28.w,
                    height: 28.w,
                    alignment: Alignment.center,
                    decoration: BoxDecoration(shape: BoxShape.circle, color: AppRole.accentSoft),
                    child: TextWidget('${i + 1}', style: context.bodySmall.w700.colorExt(AppRole.accentText)),
                  ),
                  AppSpace.md.wBox,
                  Expanded(child: TextWidget(_steps[i].tr(), style: context.bodyMedium.colorExt(AppRole.textSecondary))),
                ],
              ),
            ),
          ],
        ],
      ),
    );
  }
}

