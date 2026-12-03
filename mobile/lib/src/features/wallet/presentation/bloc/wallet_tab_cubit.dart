import 'package:general/src/core/index.dart';

/// Which tab of the wallet is selected (coins, then the tabs features added), so the header and the tab bar draw the right
/// colour and balance card. It is the wallet's own state: the gateways' purchase bloc used to carry it.
class WalletTabCubit extends Cubit<int> {
  WalletTabCubit() : super(0);

  void select(int index) => emit(index);
}
