import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/presentation/home_rooms/bloc/home_bloc.dart';
import 'package:general/src/features/room/home_looks/shared/themed_discover_body.dart';

/// asri's Discover surface: [ThemedDiscoverBody] at 10pt side padding with
/// the asri heading. The body itself lives once in the shared shell.
class HeaderTabsDiscoverBody extends StatelessWidget {
  final HomeBloc bloc;

  const HeaderTabsDiscoverBody({super.key, required this.bloc});

  @override
  Widget build(BuildContext context) => ThemedDiscoverBody(
        bloc: bloc,
        horizontalPadding: 10,
        sectionTitle: (context, text) => TextWidget(
          text,
          style: context.bodyMedium.bold.size(15),
        ),
      );
}
