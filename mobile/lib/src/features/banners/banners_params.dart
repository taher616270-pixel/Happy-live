import 'package:general/src/core/index.dart';

/// What the app asks the server for one strip: the place of the page that draws it (the page names it, the server announces it).
class StripParams extends Equatable {
  const StripParams({required this.place});

  final String place;

  @override
  List<Object?> get props => [place];
}
