import 'package:general/src/core/base/first_info_gate.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/index.dart';

/// The base's frame around the screen a feature put in [firstInfoPlace]: no back, and a way out only by signing out.
class FirstInfoPage extends StatelessWidget {
  const FirstInfoPage({super.key});

  @override
  Widget build(BuildContext context) {
    final missing = MyDataModel.getInstance().missingInfo;
    return PopScope(
      canPop: false,
      child: Stack(
        children: [
          PlaceView(firstInfoPlace, args: {'missing': missing}),
          SafeArea(
            child: Align(
              alignment: AlignmentDirectional.topEnd,
              child: Padding(
                padding: EdgeInsets.all(AppSpace.md.w),
                child: AppButton(
                  key: const ValueKey('first_info_sign_out'),
                  label: StringManager.logOut.tr(),
                  variant: AppButtonVariant.ghost,
                  onPressed: DioFactory.signOutLocally,
                  expand: false,
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}
