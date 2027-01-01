import 'package:general/src/features/vip/vip.dart';

/// What a pull down on an empty or failed VIP screen runs: ask the levels (or the bag) again and finish when the answer is in, so the spinner
/// stays exactly as long as the load.
class VipReload {
  const VipReload._();

  static Future<void> center() => _run(const GetVipCenterEvent(), (s) => s.requestState);

  static Future<void> bag() => _run(const GetVipBagEvent(), (s) => s.requestStateVipBag);

  static Future<void> _run(VipCenterEvents event, RequestState Function(VipStates) read) async {
    final bloc = di<VipCenterBloc>();
    bloc.add(event);
    await Future<void>.delayed(Duration.zero);
    if (read(bloc.state).isLoading) await bloc.stream.firstWhere((s) => !read(s).isLoading);
  }
}
