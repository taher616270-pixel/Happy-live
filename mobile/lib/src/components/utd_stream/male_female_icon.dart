import 'package:general/src/core/index.dart';

class MaleFemaleIcon extends StatelessWidget {
  final int? maleOrFeamle;
  final int? age;
  final double? height;
  final double? width;
  const MaleFemaleIcon(
      {this.maleOrFeamle, this.age, this.height, this.width, super.key});

  @override
  Widget build(BuildContext context) {
    final Color fill = maleOrFeamle == 1 ? AppRole.info : AppRole.accent;
    final Color ink = ColorManager.readableInk(AppRole.onDark, [fill]);
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 5, vertical: 1),
      decoration: BoxDecoration(
        color: fill,
        borderRadius: BorderRadius.circular(80.r),
      ),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          SizedBox(
            child: Icon(
              maleOrFeamle == 1 ? Icons.male : Icons.female,
              size: 12.r,
              color: ink,
            ),
          ),
          5.wBox,
          Text(
            age == 0 ? '' : age.toString(),
            style: context.bodyMedium.size(8).colorExt(ink),
          )
        ],
      ),
    );
  }
}
