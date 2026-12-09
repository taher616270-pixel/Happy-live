import 'package:general/src/components/id_look/id_look_model.dart';
import 'package:general/src/components/id_look/id_look_entity.dart';
import 'package:general/src/features/auth/auth.dart';

import 'package:general/src/core/index.dart';

class MainResponseModel extends Equatable {
  final List<Agency> agency;
  final List<User> user;

  const MainResponseModel({required this.agency, required this.user});

  factory MainResponseModel.fromJson(Map<String, dynamic> json) {
    return MainResponseModel(
      agency: (json['agency'] is List ? json['agency'] as List : const [])
          .whereType<Map<String, dynamic>>()
          .map((e) => Agency.fromJson(e))
          .toList(),
      user: (json['user'] is List ? json['user'] as List : const [])
          .whereType<Map<String, dynamic>>()
          .map((e) => User.fromJson(e))
          .toList(),
    );
  }

  @override
  List<Object?> get props => [agency, user];
}

class Agency extends Equatable {
  final int id;
  final String name;
  final String image;
  final Owner owner;

  const Agency({
    required this.id,
    required this.name,
    required this.image,
    required this.owner,
  });

  factory Agency.fromJson(Map<String, dynamic> json) {
    return Agency(
      id: parseValue<int>(json['id'], 0),
      name: parseValue<String>(json['name'], ''),
      image: parseValue<String>(json['image'], ''),
      owner: json['owner'] is Map<String, dynamic>
          ? Owner.fromJson(json['owner'])
          : Owner.fromJson(const {}),
    );
  }

  Map<String, dynamic> toShippingAgentMap() {
    return {
      'id': id,
      'name': name,
      'image': image,
      'owner_id': owner.id,
      'owner_image': owner.owmnerImage,
      'owner_name': owner.name,
      'phone': owner.phone,
      'uid': owner.uid,
      'payment_getaway': owner.paymentGetaway,
      'countries': owner.countries,
      'frame': owner.frame,
      'frame_id': owner.frameId,
      'level': owner.level,
      'vip': owner.vip,
      'charge_count': owner.chargeCount,
    };
  }

  @override
  List<Object?> get props => [id, name, image, owner];
}

class Owner extends Equatable {
  final int id;
  final String name;
  final String phone;
  final String image;
  final String owmnerImage;
  final String uid;
  final List<dynamic> paymentGetaway;
  final List<dynamic> countries;
  final String frame;
  final int frameId;
  final int level;
  final dynamic vip;
  final int chargeCount;

  const Owner({
    required this.id,
    required this.name,
    required this.phone,
    required this.image,
    required this.owmnerImage,
    required this.uid,
    required this.paymentGetaway,
    required this.countries,
    required this.frame,
    required this.frameId,
    required this.level,
    required this.vip,
    required this.chargeCount,
  });

  factory Owner.fromJson(Map<String, dynamic> json) {
    return Owner(
      id: parseValue<int>(json['id'], 0),
      name: parseValue<String>(json['name'], ''),
      phone: parseValue<String>(json['phone'], ''),
      image: parseValue<String>(json['image'], ''),
      owmnerImage: parseValue<String>(json['owner_image'], ''),
      uid: parseValue<String>(json['uid'], ''),
      paymentGetaway: parseValue<List<dynamic>>(json['payment_getaway'], []),
      countries: parseValue<List<dynamic>>(json['countries'], []),
      frame: parseValue<String>(json['frame'], ''),
      frameId: parseValue<int>(json['frame_id'], 0),
      level: parseValue<int>(json['level'], 0),
      vip: json['vip'] ?? 0,
      chargeCount: parseValue<int>(json['charge_count'], 0),
    );
  }

  @override
  List<Object?> get props => [
        id,
        name,
        phone,
        image,
        uid,
        paymentGetaway,
        countries,
        frame,
        frameId,
        level,
        vip,
        chargeCount
      ];
}

class User extends Equatable {
  final int id;
  final String uid;
  final String name;
  final String image;
  final String coloredName;
  /// The server's level object as it came; the levels feature reads it.
  final Map<String, dynamic> level;
  final String? idImage;
  final ImageColorEntity? imageColorEntity;

  const User({
    required this.id,
    required this.uid,
    required this.name,
    required this.image,
    required this.coloredName,
    required this.level,
    required this.idImage,
    required this.imageColorEntity,
  });

  factory User.fromJson(Map<String, dynamic> json) {
    return User(
      id: parseValue<int>(json['id'], 0),
      uid: parseValue<String>(json['uid'], ''),
      name: parseValue<String>(json['name'], ''),
      image: parseValue<String>(json['image'], ''),
      coloredName: parseValue<String>(json['colored_name'], ''),
      level: json['level'] is Map<String, dynamic>
          ? Map<String, dynamic>.from(json['level'])
          : const <String, dynamic>{},
      idImage: parseValue<String>(json['id_image'], ''),
      imageColorEntity: ImageColorModel.fromPayload(json),
    );
  }

  @override
  List<Object?> get props =>
      [id, uid, name, image, level, idImage, imageColorEntity,coloredName];
}
