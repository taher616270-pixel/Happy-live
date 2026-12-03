import 'package:general/src/core/index.dart';

class SystemOfficialParam extends Equatable {
  final int type;
  final int page;

  const SystemOfficialParam({
    required this.type,
    required this.page,
  });

  @override
  List<Object?> get props => [type, page];
}
