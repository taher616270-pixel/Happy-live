import 'package:general/src/core/index.dart';
import 'package:general/src/features/agency/agency.dart';
import 'package:general/src/features/agency/presentation/search_agency_screen/view/show_hosts_agency.dart';

/// The agency pages an H5 page in core's `WebViewEvents` can open
/// (`host_agency:<id>`). `AgencyModule` installs it on `WebViewBridge`.
void openHostsAgencyFromWeb(String agencyId) {
  di<ShowAgencyBloc>().add(
    ShowAgencyEvent(agencyId: int.parse(agencyId), isFirstLoading: true),
  );
  final context = SafeNavigator.context;
  if (context == null) return;
  Navigator.push(
    context,
    MaterialPageRoute(
      builder: (context) {
        return const ShowHostsAgency(agencyData: null, isProfile: true);
      },
    ),
  );
}
