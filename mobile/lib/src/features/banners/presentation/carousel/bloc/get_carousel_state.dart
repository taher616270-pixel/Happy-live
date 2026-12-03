part of 'get_carousel_bloc.dart';

/// What one strip holds: the banners the server answered for its place and how the request stands.
class StripState extends Equatable {
  const StripState({this.state = RequestState.idle, this.items = const []});

  final RequestState state;
  final List<CarouselEntity> items;

  @override
  List<Object?> get props => [state, items];
}

class GetCarouselState extends Equatable {
  /// Per place (the name the page gives its strip): the banners of the strip.
  final Map<String, StripState> strips;

  /// Per place: the page of the slider the user is on (the dots follow it).
  final Map<String, int> pages;

  const GetCarouselState({
    this.strips = const {},
    this.pages = const {},
  });

  StripState strip(String place) => strips[place] ?? const StripState();

  int pageOf(String place) => pages[place] ?? 0;

  @override
  List<Object?> get props => [strips, pages];

  GetCarouselState withStrip(String place, StripState strip) =>
      GetCarouselState(strips: {...strips, place: strip}, pages: pages);

  GetCarouselState withPage(String place, int page) =>
      GetCarouselState(strips: strips, pages: {...pages, place: page});
}
