import 'package:general/src/core/utils/methods.dart';

/// One row of "what this user received": how many, and the item. [itemKey] is the server key the item sits
/// under; the feature that reads the row names it.
class ReceivedItemModel {
  final String num;

  final ReceivedItemInfo data;

  ReceivedItemModel({required this.num, required this.data});

  factory ReceivedItemModel.fromJson(Map<String, dynamic> json, {required String itemKey}) {
    return ReceivedItemModel(
        num: parseValue<String>(json['num'], ''),
        data: json[itemKey] is Map<String, dynamic>
            ? ReceivedItemInfo.fromJson(json[itemKey])
            : ReceivedItemInfo(img: '', name: ''));
  }
}

class ReceivedItemInfo {
  final String img;
  final String name;
  ReceivedItemInfo({required this.img, required this.name});

  factory ReceivedItemInfo.fromJson(Map<String, dynamic> json) {
    return ReceivedItemInfo(
      img: parseValue<String>(json['img'], ''),
      name: parseValue<String>(json['name'], ''),
    );
  }
}
