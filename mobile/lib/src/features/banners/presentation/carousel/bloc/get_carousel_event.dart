part of 'get_carousel_bloc.dart';

sealed class GetCarouselEvent extends Equatable {
  const GetCarouselEvent();

  @override
  List<Object?> get props => [];
}

/// Asks the server for the banners of one place (the name a page gives its strip).
final class GetStripEvent extends GetCarouselEvent {
  final String place;
  final bool isLoading;

  const GetStripEvent(this.place, {this.isLoading = true});

  @override
  List<Object?> get props => [place, isLoading];
}

final class ChangeStripPage extends GetCarouselEvent {
  final String place;
  final int index;

  const ChangeStripPage({required this.place, required this.index});

  @override
  List<Object?> get props => [place, index];
}
