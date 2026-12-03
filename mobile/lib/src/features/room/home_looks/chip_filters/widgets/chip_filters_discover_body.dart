import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/presentation/home_rooms/bloc/home_bloc.dart';
import 'package:general/src/features/room/home_looks/shared/themed_discover_body.dart';

/// zujaji (NEXO)'s Discover surface: [ThemedDiscoverBody] at 16pt side
/// padding with the NEXO heading. The body itself lives once in the shared
/// shell.
class ChipFiltersDiscoverBody extends StatelessWidget {
  final HomeBloc bloc;

  const ChipFiltersDiscoverBody({super.key, required this.bloc});

  @override
  Widget build(BuildContext context) => ThemedDiscoverBody(
        bloc: bloc,
        horizontalPadding: 16,
        sectionTitle: (context, text) => Text(
          text,
          style: TextStyle(
            color: ColorManager.textPrimary,
            fontWeight: FontWeight.bold,
            fontSize: 15.sp,
          ),
        ),
      );
}
