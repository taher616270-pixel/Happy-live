import 'package:equatable/equatable.dart';

class UserProfileEntity extends Equatable {
  final String? image;
  final int? gender;
  final String? imageId;
  final String? birthday;
  final int? age;

  /// The day the account was made (Y-m-d), from the server's profile card.
  final String? joinedAt;

  const UserProfileEntity({
    this.image,
    this.gender,
    this.imageId,
    this.birthday,
    this.age,
    this.joinedAt,
  });

  @override
  List<Object?> get props => [image, gender, imageId, birthday, age, joinedAt];
}
