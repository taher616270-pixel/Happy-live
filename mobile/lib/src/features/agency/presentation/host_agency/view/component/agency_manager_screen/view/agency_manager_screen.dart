import 'package:general/src/components/id_look/decorated_id_view.dart';
import 'package:general/src/components/value_format/value_format.dart';
import 'package:general/src/features/agency/agency_user_fields.dart';
import 'package:general/src/features/agency/domain/my_agency.dart';
import 'package:general/src/features/agency/agency_owner_display.dart';
import 'package:general/src/features/agency/agency_routes.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/place_value.dart';
import 'package:general/src/features/agency/agency_strings.dart';
import 'package:general/src/features/agency/agency_colors.dart';
import 'package:general/src/features/agency/agency_assets.dart';
import 'package:flutter/cupertino.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/widgets/public_id/public_id_view.dart';
import 'package:general/src/features/agency/presentation/host_agency/view/component/agency_manager_screen/view/user_level_container.dart';
import 'package:general/src/features/agency/agency.dart';
import 'package:general/src/features/agency/api.dart';
import 'package:general/src/features/agency/presentation/host_agency/view/component/agency_manager_screen/view/own_agency_watcher.dart';
import 'package:general/src/features/agency/domain/entity/agency_more_info_entity.dart';
import 'package:general/src/features/agency/domain/entity/agency_target_entity.dart';
import 'package:general/src/features/agency/presentation/host_agency/bloc/fetch_agency_admins/fetch_agency_admins_bloc.dart';
import 'package:general/src/features/agency/presentation/host_agency/bloc/fetch_agency_heros/fetch_agency_heros_bloc.dart';
import 'package:general/src/features/agency/presentation/host_agency/bloc/fetch_agency_stars/fetch_agency_stars_bloc.dart';
import 'package:general/src/features/agency/presentation/host_agency/view/component/agency_manager_screen/view/widgets/custom_row_widget.dart';
import 'package:general/src/features/agency/presentation/host_agency/view/component/agency_member_screen/components/daily_data.dart';
import 'package:general/src/features/agency/presentation/host_agency/view/component/agency_member_screen/components/monthly_data.dart';
import 'package:general/src/features/agency/presentation/host_agency/view/component/withdraw/dollars_view.dart';
import 'package:general/src/features/agency/presentation/host_agency/view/widgets/add_all_datat_dialog.dart';
import 'package:general/src/features/agency/presentation/host_agency/view/widgets/monthly_data_item_widget.dart';
import 'package:general/src/features/agency/presentation/host_agency/view/widgets/target_stats_grid.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';

import '../../../../bloc/fetch_more_info_agency/fetch_more_info_agency_bloc.dart';

part '../../../widgets/dialog_remove_anchor.dart';

part '../../../widgets/first_tab_manager_screen.dart';

part '../../../widgets/tab_bar_view_application.dart';

part '../../../widgets/tab_bar_view_record.dart';

part '../../../widgets/user_row_application.dart';

part 'componants/admins_screen.dart';

part 'componants/header_body.dart';

part 'componants/heros_screen.dart';

part 'componants/identity_setting_screen.dart';

part 'componants/join_requests_screen.dart';

part 'componants/stars_screen.dart';

part 'widgets/user_row_member.dart';

part 'widgets/user_row_record.dart';

class AgencyManagerScreen extends StatefulWidget {
  final String? agencyId;

  const AgencyManagerScreen({super.key, this.agencyId});

  @override
  State<AgencyManagerScreen> createState() => _AgencyManagerScreenState();
}

// Default to a valid "year / month" so the ~10 `.value.split('/')[1]` call sites
// across the agency feature never throw RangeError on the old '' default (which
// crashed the agency screens on entry/refresh — "tapping an agency kicks you out").
final ValueNotifier<String> secondTabAgencyTimeFilter = ValueNotifier(
  "${DateTime.now().year} / ${DateTime.now().month}",
);
final ValueNotifier<String> firstTabAgencyTimeFilter = ValueNotifier(
  "${DateTime.now().year} / ${DateTime.now().month}",
);
final ValueNotifier<String> agencyIdsFilter = ValueNotifier('');

class _AgencyManagerScreenState extends State<AgencyManagerScreen>
    with TickerProviderStateMixin {
  final _informationAgencyBloc = di<InformationAgencyBloc>();
  late final TickerProvider _tickerProvider;
  TabController? controller;
  bool _isDialogShown = false;

  @override
  void initState() {
    secondTabAgencyTimeFilter.value =
        (secondTabAgencyTimeFilter.value == '')
            ? "${DateTime.now().year} / ${DateTime.now().month}"
            : secondTabAgencyTimeFilter.value;
    firstTabAgencyTimeFilter.value =
        (firstTabAgencyTimeFilter.value == '')
            ? "${DateTime.now().year} / ${DateTime.now().month}"
            : firstTabAgencyTimeFilter.value;

    _loadAgencyData();
    _awaitOwnAgency();
    _tickerProvider = this;
    // أنشئ الـTabController هنا (initState) — إنشاؤه داخل build/listener بيعمل
    // createTicker → InheritedWidget lookup في توقيت غلط → crash
    // (_debugCheckStateIsActiveForAncestorLookup / _dependents).
    // الافتراضي = مركز المضيف (index 1) وإن كان العام أول تبويب في الترتيب.
    controller = _buildController();
    super.initState();
  }

  late final OwnAgencyWatcher _ownAgencyWatcher = OwnAgencyWatcher(
    stream: di<FetchUserDataBloc>().stream,
    ownAgencyId: ownAgencyId,
    onArrived: _loadAgencyData,
    isAlive: () => mounted,
  );

  /// The profile may arrive after this screen opened (it was loaded before the
  /// agency was granted): load the agency data as soon as it carries one.
  void _awaitOwnAgency() {
    if ((widget.agencyId ?? '').isNotEmpty) return;
    _ownAgencyWatcher.start();
  }

  void _loadAgencyData() {
    if (!_informationAgencyBloc.state.requestState.isLoaded ||
        ((_informationAgencyBloc.state.data?.id ?? -1) !=
            (MyDataModel.getInstance().myAgencyModel?.id ?? 0)) ||
        (widget.agencyId != null && widget.agencyId != '')) {
      // The own agency may not be in the profile yet; the bloc then answers
      // "no data" without asking about another agency, and the profile is
      // refreshed so the agency can load once it arrives (#1248).
      _informationAgencyBloc.add(
        InformationAgencyEvent(
          month: secondTabAgencyTimeFilter.value.split('/')[1],
          year: secondTabAgencyTimeFilter.value.split('/')[0],
          isFirstLoading: !(_informationAgencyBloc.state.requestState.isLoaded),
          agencyId: widget.agencyId,
        ),
      );
      if ((widget.agencyId ?? '').isEmpty && ownAgencyId() == null) {
        di<FetchUserDataBloc>().add(const FetchMyDataEvent(isLoading: false));
      }
    }
    // FetchMoreInfoAgencyBloc is a long-lived singleton whose requestState
    // stays `loaded` forever once it loads once — so, like InformationAgencyBloc
    // above, an agency switch (join/leave) must also force a refetch here, not
    // just a never-loaded state.
    final bool moreInfoAgencyChanged =
        (di<FetchMoreInfoAgencyBloc>().state.loadedAgencyId ?? -1) !=
        (MyDataModel.getInstance().myAgencyModel?.id ?? 0);
    if (!di<FetchMoreInfoAgencyBloc>().state.requestState.isLoaded ||
        moreInfoAgencyChanged ||
        (widget.agencyId != null && widget.agencyId != '')) {
      di<FetchMoreInfoAgencyBloc>().add(
        FetchMoreInfoForMonthEvent(
          month: secondTabAgencyTimeFilter.value.split('/')[1],
          year: secondTabAgencyTimeFilter.value.split('/')[0],
          agencyId:
              (MyDataModel.getInstance().myAgencyModel?.id ??
                      widget.agencyId ??
                      0)
                  .toString(),
          page:
              (di<FetchMoreInfoAgencyBloc>().state.userTargetCurrentPage)
                  .toString(),
        ),
      );
    }
    if (!di<FetchMoreInfoAgencyBloc>().state.hostsRequestState.isLoaded ||
        moreInfoAgencyChanged ||
        (widget.agencyId != null && widget.agencyId != '')) {
      di<FetchMoreInfoAgencyBloc>().add(
        HostSAgencyDataUCEvent(
          month: '${DateTime.now().month}',
          year: '${DateTime.now().year}',
          agencyId:
              (MyDataModel.getInstance().myAgencyModel?.id ??
                      widget.agencyId ??
                      0)
                  .toString(),
        ),
      );
    }
  }

  /// كنترولر للطاقم فقط. المضيف العضو مالوش تبويبات أصلًا (بيشوف محتوى مركز
  /// المضيف على طول)، فبيرجع null — مفيش كنترولر ولا TabBarView يتعارض معاه.
  TabController? _buildController() => _isAgencyStaff
      ? TabController(
          length: _staffTabsCount,
          initialIndex: _hostCenterTabIndex,
          vsync: _tickerProvider,
        )
      : null;

  /// مَن يرى تبويبَي «عام» و«التارجت»: مالك الوكالة أو أدمنها. المضيف العضو
  /// يرى «مركز المضيف» وحده. مصدر واحد للشرط يُمرَّر لشريط التبويبات ويُبنى
  /// عليه عدد التابات وأطفال TabBarView — أي اختلاف بين التلاتة = كراش.
  ///
  /// أوضح إشارة للملكية في نفس الحمولة هي `owner.id` مقارنةً بهوية المستخدم
  /// الحالي، فهي المقدَّمة هنا. `user_agency_status` تُقبل كإشارة إضافية فقط
  /// (للأدمن) لأن السيرفر بيحسبها من وظيفة المستخدم الإدارية **بدون تقييد
  /// بالوكالة المعروضة**، فأدمن وكالة تانية بياخد 1 وهو بيتفرّج على وكالة
  /// مش بتاعته — إصلاحها شغل سيرفر.
  ///
  /// وإخفاء التبويب تحسين تجربة لا حماية: بيانات «عام» و«التارجت» لسه
  /// متاحة من الـAPI لحد ما السيرفر يتظبط.
  bool get _isAgencyStaff {
    final data = _informationAgencyBloc.state.data;
    final int? ownerId = data?.owner?.id;
    final int myId = MyDataModel.getInstance().id ?? 0;
    if (ownerId != null && ownerId != 0 && ownerId == myId) return true;
    return AgencyRoles.has(2) || (data?.userStates ?? 0) == 1;
  }

  /// The owner's agency has no picture or no bio yet: the Agency Center asks for them (the window opens by itself once, and from the
  /// page's button after that) before it shows anything else.
  bool get _infoMissing {
    final data = _informationAgencyBloc.state.data;
    return _informationAgencyBloc.state.requestState.isLoaded &&
        data != null &&
        AgencyRoles.has(2) &&
        ((data.img ?? '').isEmpty || (data.bio ?? '').isEmpty);
  }

  /// عام + مركز المضيف + التارجت — نفس عدد أطفال TabBarView بالظبط.
  static const int _staffTabsCount = 3;

  /// الافتراضي المفتوح دائمًا «مركز المضيف»، وهو التاني بعد «عام».
  static const int _hostCenterTabIndex = 1;

  /// The floating button an addon put in [agencyManagerFabSlot] (the host level), or none.
  Widget? _addonFloatingButton(BuildContext context) {
    final entries = agencyManagerFabSlot.visible();
    return entries.isEmpty ? null : entries.first.builder(context);
  }

  @override
  void dispose() {
    _ownAgencyWatcher.dispose();
    controller?.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return AppScaffold(
      // The bar is the page's top bar (the theme's header), never a sliver: inside the scroll view it had no height to fill, and a named theme's
      // header gradient (a SizedBox.expand) asked for an infinite one (Taha 11-24). Here it is also there while the page loads or fails.
      appBar: AppBarWidget(
        title: AgencyStrings.agencyCenter.tr(),
        height: 70.h,
        iconLasted: AgencyRoles.has(2) ? const _SettingsAction() : const SizedBox(),
      ),
      floatingActionButton: _addonFloatingButton(context),
      body: _withTopPlace(
        Container(
        color: ColorManager.scaffoldBgAlt,
        child: BlocConsumer<InformationAgencyBloc, InformationAgencyState>(
          bloc: _informationAgencyBloc,
          listener: (context, state) {
            // حالة المستخدم بتوصل بعد اللود، فممكن يتحوّل من «عضو» (بلا
            // تبويبات) إلى «طاقم» (تلات تبويبات) أو العكس. أعِد إنشاء
            // الـcontroller بعد الإطار الحالي — مش داخل الـbuild/listener
            // مباشرةً — لتفادي الـcrash، مع setState ليُعاد البناء بالجديد.
            if ((controller != null) != _isAgencyStaff) {
              WidgetsBinding.instance.addPostFrameCallback((_) {
                if (!mounted) return;
                controller?.dispose();
                setState(() {
                  controller = _buildController();
                });
              });
            }
            if (!_isDialogShown && _infoMissing) {
              _isDialogShown = true;
              showCustomDialog(context, _informationAgencyBloc.state.data!);
            }
          },
          builder: (context, state) {
            if (state.requestState.isError) {
              return Padding(
                padding: context.paddingOnly(start: 10, end: 10),
                child: Align(
                  alignment: AlignmentDirectional.center,
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.center,
                    mainAxisAlignment: MainAxisAlignment.center,
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Icon(
                        Icons.error_outline_rounded,
                        size: 90.h,
                        color: ColorManager.secondaryText,
                      ),
                      10.hBox,
                      TextWidget(
                        AgencyStrings.noAgencyDataNowTitle.tr(),
                        textAlign: TextAlign.center,
                        style: context.bodyLarge.w600.colorExt(
                          ColorManager.textPrimary,
                        ),
                      ),
                      5.hBox,
                      TextWidget(
                        AgencyStrings.noAgencyDataNowSubTitle.tr(),
                        textAlign: TextAlign.center,
                        style: context.bodyMedium.copyWith(
                          color: ColorManager.secondaryText,
                          height: 1.30,
                        ),
                      ),
                      50.hBox,
                      Padding(
                        padding: context.paddingSymmetric(horizontal: 30),
                        child: AppButton.styled(
                          title: StringManager.refresh.tr(),
                          backgroundColor: ColorManager.transparent,
                          titleColor: AppRole.accent,
                          borderColor: AppRole.accent,
                          fontWeight: FontWeight.w400,
                          onPressed: () {
                            _informationAgencyBloc.add(
                              InformationAgencyEvent(
                                month:
                                    secondTabAgencyTimeFilter.value.split(
                                      '/',
                                    )[1],
                                year:
                                    secondTabAgencyTimeFilter.value.split(
                                      '/',
                                    )[0],
                                isFirstLoading:
                                    !(_informationAgencyBloc
                                        .state
                                        .requestState
                                        .isLoaded),
                                agencyId:
                                    widget.agencyId ??
                                    (MyDataModel.getInstance()
                                                .myAgencyModel
                                                ?.id ??
                                            1)
                                        .toString(),
                              ),
                            );
                          },
                        ),
                      ),
                    ],
                  ),
                ),
              );
            }

            return AppAsyncView(
              reqState: state.requestState,
              title: AgencyStrings.noAgencyDataNowTitle.tr(),
              subTitle: AgencyStrings.noAgencyDataNowSubTitle.tr(),
              child: Container(
                padding: context.paddingSymmetric(horizontal: 8),
                height: ScreenUtil().screenHeight,
                width: ScreenUtil().screenWidth,
                child: RefreshIndicator(
                  onRefresh: () async {
                    secondTabAgencyTimeFilter.value =
                        "${DateTime.now().year} / ${DateTime.now().month}";
                    _informationAgencyBloc.add(
                      InformationAgencyEvent(
                        month: secondTabAgencyTimeFilter.value.split('/')[1],
                        year: secondTabAgencyTimeFilter.value.split('/')[0],
                        agencyId:
                            widget.agencyId ??
                            (MyDataModel.getInstance().myAgencyModel?.id ?? 1)
                                .toString(),
                      ),
                    );
                    di<FetchMoreInfoAgencyBloc>().add(
                      FetchMoreInfoForMonthEvent(
                        month: secondTabAgencyTimeFilter.value.split('/')[1],
                        year: secondTabAgencyTimeFilter.value.split('/')[0],
                        agencyId:
                            (MyDataModel.getInstance().myAgencyModel?.id ?? 0)
                                .toString(),
                        page:
                            (di<FetchMoreInfoAgencyBloc>()
                                    .state
                                    .userTargetCurrentPage)
                                .toString(),
                      ),
                    );
                    di<FetchMoreInfoAgencyBloc>().add(
                      HostSAgencyDataUCEvent(
                        month: '${DateTime.now().month}',
                        year: '${DateTime.now().year}',
                        agencyId:
                            (MyDataModel.getInstance().myAgencyModel?.id ?? 0)
                                .toString(),
                      ),
                    );
                    Places.call('wallet.balance', {'op': 'refresh'});
                    di<AgencyHostReportBloc>().add(
                      AgencyHostReportEvent(
                        isFirsLoading: true,
                        mounth: '${DateTime.now().month}',
                        year: '${DateTime.now().year}',
                      ),
                    );
                  },
                  child: CustomScrollView(
                    slivers: [
                      if (_infoMissing)
                        // Dina 11-21: this was a blank surface, so once the window was closed the owner saw an empty page with no word
                        // and no way back to it. The page says what is missing and its button opens the window again.
                        SliverToBoxAdapter(
                          child: SizedBox(
                            height: ScreenUtil().screenHeight * 0.7,
                            child: AppEmptyState(
                              title: AgencyStrings.agencyInfoMissingTitle,
                              message: AgencyStrings.agencyInfoMissingHint,
                              actionLabel: AgencyStrings.agencyAddInfo,
                              onAction: () => showCustomDialog(
                                context,
                                _informationAgencyBloc.state.data!,
                              ),
                              primaryAction: true,
                            ),
                          ),
                        )
                      else ...[
                        SliverToBoxAdapter(child: _HeaderBody(state: state)),
                        // المضيف العضو مايشوفش تبويبات خالص: اسم الوكالة مكان
                        // الشريط، وتحته محتوى مركز المضيف على طول. الطاقم بس
                        // هو اللي بيتبني له TabBar/TabBarView، وبنفس الكنترولر
                        // اللي وجوده مربوط بنفس الشرط.
                        if (controller == null) ...[
                          SliverToBoxAdapter(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                15.hBox,
                                if ((state.data?.name ?? '').isNotEmpty)
                                  Padding(
                                    padding: context.paddingSymmetric(
                                      horizontal: 10,
                                    ),
                                    child: TextWidget(
                                      state.data?.name ?? '',
                                      // اسم من المستخدم — ما يمرّش على الترجمة.
                                      isTranslate: false,
                                      maxLines: 1,
                                      overflow: TextOverflow.ellipsis,
                                      style: context.bodyMedium
                                          .size(14)
                                          .w600
                                          .colorExt(ColorManager.textPrimary),
                                    ),
                                  ),
                                10.hBox,
                              ],
                            ),
                          ),
                          SliverToBoxAdapter(
                            child: SizedBox(
                              height: ScreenUtil().screenHeight * 0.7,
                              child: const FirstTabManagerScreen(),
                            ),
                          ),
                        ] else ...[
                          SliverToBoxAdapter(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                15.hBox,
                                // الفرع ده مابيتبنيش إلا والكنترولر موجود،
                                // والكنترولر مابيتبنيش إلا للطاقم — فالتلات
                                // تبويبات ثابتة هنا، ومفيش أي شرط تاني ممكن
                                // يخلّي عددها يختلف عن طول الكنترولر.
                                TabBarAgency(
                                  isOwner: true,
                                  controller: controller,
                                ),
                                10.hBox,
                              ],
                            ),
                          ),
                          SliverToBoxAdapter(
                            child: SizedBox(
                              height: ScreenUtil().screenHeight * 0.7,
                              child: AppTabPages(
                                controller: controller,
                                children: [
                                  // العام (Public) أولًا ليطابق ترتيب
                                  // التبويبات؛ الافتراضي المفتوح يظل مركز
                                  // المضيف. الترتيب هنا لازم يطابق
                                  // [TabBarAgency] و[_staffTabsCount].
                                  TabBarViewApplication(state: state),
                                  const FirstTabManagerScreen(),
                                  TabBarViewData(
                                    month:
                                        secondTabAgencyTimeFilter.value.split(
                                          '/',
                                        )[1],
                                    year:
                                        secondTabAgencyTimeFilter.value.split(
                                          '/',
                                        )[0],
                                  ),
                                ],
                              ),
                            ),
                          ),
                        ],
                      ],
                    ],
                  ),
                ),
              ),
            );
          },
        ),
      ),
      ),
    );
  }

  /// What a feature put in the place `owner_page.top` (the BD's invitations that wait for the owner's yes) above [page]; the page itself when nobody did.
  Widget _withTopPlace(Widget page) {
    final above = <Widget>[
      for (final entry in Places.entries(ownerPageTopPlace))
        if (entry.get<Widget Function(BuildContext)>('builder') case final builder?) builder(context),
    ];
    return above.isEmpty ? page : Column(children: [...above, Expanded(child: page)]);
  }
}

/// The settings button of the bar, in the bar's ink (the icon and its word take the colour the header gives its actions, so it reads on any theme).
class _SettingsAction extends StatelessWidget {
  const _SettingsAction();

  @override
  Widget build(BuildContext context) {
    final ink = IconTheme.of(context).color;
    return IconButton(
      key: const ValueKey('agency_center_settings'),
      onPressed: () => context.pushNamedRoute(AgencyRoutes.agencySettingScreen),
      icon: Column(
        children: [
          Icon(Icons.settings, color: ink),
          TextWidget(StringManager.settings.tr(), style: context.bodyMedium.copyWith(color: ink)),
        ],
      ),
    );
  }
}
