import 'package:general/src/features/agency/agency_user_fields.dart';
import 'package:general/src/features/agency/agency_routes.dart';
import 'package:general/src/features/agency/agency_strings.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/agency/presentation/host_agency/view/component/agency_manager_screen/view/agency_manager_screen.dart';

class AgencySettingScreen extends StatefulWidget {
  final int? initialIndex;

  const AgencySettingScreen({super.key, this.initialIndex});

  @override
  State<AgencySettingScreen> createState() => _AgencySettingScreenState();
}

class _AgencySettingScreenState extends State<AgencySettingScreen>
    with SingleTickerProviderStateMixin {
  late TabController _tabController;
  late int _tabLength;

  @override
  void initState() {
    super.initState();
    _tabLength = (AgencyRoles.has(2)) ? 2 : 1;
    _tabController = TabController(
        length: _tabLength,
        vsync: this,
        initialIndex: widget.initialIndex ?? 0);
    _tabController.addListener(() {
      setState(() {});
    });
  }

  @override
  void dispose() {
    _tabController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return AppScaffold(
      appBar: AppBarWidget(
        title: AgencyStrings.agencySetting.tr(),
        iconLasted:
            _tabController.index == _tabLength - 1 // Last tab is Join Requests
                ? AppButton(
                    label: AgencyStrings.record,
                    key: const ValueKey('agency_settings_record'),
                    variant: AppButtonVariant.bar,
                    size: AppButtonSize.sm,
                    expand: false,
                    onPressed: () {
                      Navigator.pushNamed(
                          context, AgencyRoutes.agencyMembersHistoryScreen);
                    },
                  )
                : null,
      ),
      body: Column(
        children: [
          Padding(
            padding: context.paddingSymmetric(horizontal: 10),
            child: AppTabBar(
              controller: _tabController,
              isScrollable: true,
              tabs: [
                if (AgencyRoles.has(2))
                  Text(AgencyStrings.addAdmin.tr().toUpperCase()),
                Text(AgencyStrings.joinRequests.tr().toUpperCase()),
              ],
            ),
          ),
          Expanded(
            child: AppTabPages(
              controller: _tabController,
              children: [
                if (AgencyRoles.has(2)) const IdentitySetting(),
                const JoinRequestsScreen(),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
