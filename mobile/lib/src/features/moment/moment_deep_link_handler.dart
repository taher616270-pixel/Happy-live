import 'package:general/src/features/moment/domain/entities/moment_requests.dart';
import 'package:general/src/features/moment/moment_routes.dart';
import 'package:general/src/core/base/deep_link_handler.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/moment/moment.dart';
import 'package:general/src/features/moment/presentation/view/component/moment_content/moment_content_screen.dart';

/// The unprefixed envelope `{"path": "moment", "data": {...}}` — opens a shared
/// moment. Moved verbatim out of `core/services/dynamic_link_handler.dart`,
/// which used to import `MomentModel`, `MomentBloc` and `MomentContentScreen`
/// directly.
class MomentDeepLinkHandler implements DeepLinkHandler {
  const MomentDeepLinkHandler();

  @override
  bool canHandle(DeepLink link) => link.envelope?['path'] == "moment";

  @override
  Future<void> handle(BuildContext context, DeepLink link) async {
    final Map<String, dynamic> parsedData = link.envelope!;
    MomentModel momentModel = MomentModel.fromJson(parsedData['data']);

    if (MomentContentScreen.currentMomentId == momentModel.momentId.toString()) {
      return;
    }

    if (MomentContentScreen.currentMomentId != "" &&
        MomentContentScreen.currentMomentId != momentModel.momentId.toString()) {
      Navigator.popUntil(
        context,
        (route) {
          return route.settings.name == Routes.layout;
        },
      );
      di<MomentBloc>().add(MomentShareEvent(currentMoment: momentModel));
      Navigator.pushNamed(
        context,
        MomentRoutes.content,
        arguments: MomentContentParameter(
          type: MomentType.popular,
          currentMomentIndex: 0,
          momentBloc: di<MomentBloc>(),
          momentId: momentModel.momentId,
          currentMoment: momentModel,
        ),
      );
    } else {
      di<MomentBloc>().add(MomentShareEvent(currentMoment: momentModel));
      Navigator.pushNamed(
        context,
        MomentRoutes.content,
        arguments: MomentContentParameter(
          type: MomentType.popular,
          currentMomentIndex: 0,
          momentBloc: di<MomentBloc>(),
          momentId: momentModel.momentId,
          currentMoment: momentModel,
        ),
      );
    }
  }
}
