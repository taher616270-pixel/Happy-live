import 'package:general/src/core/index.dart';

class TopParameter extends Equatable {
  final String sendOrReceiver;
  final String date;
  final String isHome;
  final String? page;

  const TopParameter(
      {required this.sendOrReceiver,
      required this.date,
      required this.isHome,
      this.page});

  @override
  List<Object?> get props => [sendOrReceiver, date, isHome, page];
}
