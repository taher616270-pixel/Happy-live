import 'package:general/src/features/banners/domain/entities/carousel_entity.dart';

class DeadImages {
  final Set<int> _ids = {};
  List<CarouselEntity>? _list;

  bool add(int id) => _ids.add(id);

  List<CarouselEntity> alive(List<CarouselEntity> list) {
    if (!identical(_list, list)) {
      _list = list;
      _ids.clear();
    }
    return list.where((item) => !_ids.contains(item.id)).toList();
  }
}
