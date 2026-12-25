import 'package:general/src/core/base/first_info_gate.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';

/// The base's frame around the screen a feature put in [firstInfoPlace]: no back, and a way out only by signing out.
///
/// The fields asked come from the server's `missing_info` list. Opening this
/// route directly (a reload, a deep link) can arrive before any my-data
/// answer has filled that list, which used to leave only the name field on
/// screen and a save the server then refused for the fields never shown.
/// So the frame asks for the user's data itself and redraws when it lands;
/// the gate still decides entry from that same answer.
class FirstInfoPage extends StatefulWidget {
  const FirstInfoPage({super.key});

  @override
  State<FirstInfoPage> createState() => _FirstInfoPageState();
}

class _FirstInfoPageState extends State<FirstInfoPage> {
  @override
  void initState() {
    super.initState();
    if (MyDataModel.getInstance().missingInfo.isEmpty) {
      di<FetchUserDataBloc>().add(const FetchMyDataEvent(isLoading: false));
    }
  }

  @override
  Widget build(BuildContext context) {
    return PopScope(
      canPop: false,
      child: Stack(
        children: [
          BlocBuilder<FetchUserDataBloc, FetchUserDataState>(
            bloc: di<FetchUserDataBloc>(),
            builder: (context, state) {
              final missing = state.userEntity?.missingInfo ??
                  MyDataModel.getInstance().missingInfo;
              return PlaceView(firstInfoPlace, args: {'missing': missing});
            },
          ),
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
