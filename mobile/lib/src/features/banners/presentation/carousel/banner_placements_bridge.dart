import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/banners/presentation/carousel/bloc/get_carousel_bloc.dart';
import 'package:general/src/features/banners/presentation/carousel/widgets/carousel_widget.dart';

/// The two places the banners fill, for the page that draws a strip of banners on top of its list:
///  - `banners.strip`: draws the strip. Args: `place` (the name the page gives its strip, the same the server announces for the feature
///    that owns the page: it is what the strip asks the server for) and, optionally, `height` (logical pixels).
///  - `banners.load`: asks for the banners of a place again (a pull-to-refresh). Args: `place`, and `isLoading` (false = no spinner).
/// The bloc is created on first use, so registering the module costs nothing.
class BannerPlacementsBridge {
  BannerPlacementsBridge(this._bloc);

  final GetCarouselBloc Function() _bloc;

  /// [feature] is the app switch of the banners feature: closed, the places are empty.
  void provide(String feature) {
    Places.register(
      'banners.strip',
      PlaceEntry(
        id: 'strip',
        feature: feature,
        data: {
          'builder': (BuildContext context, Map<String, Object?> args) {
            final place = args['place'];
            if (place is! String || place.isEmpty) return const SizedBox.shrink();
            return BannerStrip(
              key: ValueKey('banner-strip-$place'),
              place: place,
              height: (args['height'] as num?)?.toDouble(),
            );
          },
        },
      ),
    );
    Places.register(
      'banners.load',
      PlaceEntry(
        id: 'load',
        feature: feature,
        data: {
          'call': (Map<String, Object?> args) async {
            final place = args['place'];
            if (place is String && place.isNotEmpty) {
              _bloc().add(GetStripEvent(place, isLoading: args['isLoading'] != false));
            }
            return <String, Object?>{'ok': true};
          },
        },
      ),
    );
  }
}
