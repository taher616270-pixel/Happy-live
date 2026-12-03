import 'package:general/src/core/index.dart';

import 'package:general/src/features/gift/data/model/gift_supporters_model.dart';
import 'supporter_row.dart';

class SupporterList extends StatelessWidget {
  final GiftSupportersModel? topSupport;
  final bool? isSender;
  final Color? bgColor;

  const SupporterList({
    required this.topSupport,
    super.key,
    this.bgColor,
    this.isSender,
  });

  @override
  Widget build(BuildContext context) {
    return ListView.builder(
      padding: context.paddingOnly(
          bottom: 10.h, top: 0,),
      itemBuilder: (context, index) {
        return SupporterRow(
          index: index + 4,
          userTopEntity: topSupport?.otherUsers[index],
          isSender: isSender,
        );
      },
      itemCount:topSupport?.otherUsers.length ?? 0,
    );
  }
}
