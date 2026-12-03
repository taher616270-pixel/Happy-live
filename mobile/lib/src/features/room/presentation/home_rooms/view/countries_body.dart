import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';

/// Naqi home country strip - the shared area filter's strip (countries with the most active rooms, offline flags, arrow opens the
/// full dialog). While no feature fills the strip's place it takes no room at all (a blank band under the podium otherwise).
class CountriesBody extends StatelessWidget {
  final bool? isFromExplore;

  const CountriesBody({
    super.key,
    this.isFromExplore = false,
  });

  static const String place = 'home.country_bar';

  @override
  Widget build(BuildContext context) {
    if (Places.entries(place).isEmpty) return const SizedBox.shrink();
    return SizedBox(
      height: 35.h, // ui-kit-ok the height the countries strip always had (the collapsed height of its old app bar)
      child: Padding(
        padding: context.paddingSymmetric(horizontal: 10),
        child: const PlaceView(place),
      ),
    );
  }
}
