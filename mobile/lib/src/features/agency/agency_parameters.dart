import 'package:general/src/core/index.dart';

class SearchUserAgencyParam extends Equatable {
  final String? name;
  final String type;
  final String? uid;
  final String? image;
  final String? id;

  const SearchUserAgencyParam({
    this.name,
    this.uid,
    this.image,
    required this.type,
    this.id,
  });

  @override
  List<Object?> get props => [name, uid, image, id, type];
}
