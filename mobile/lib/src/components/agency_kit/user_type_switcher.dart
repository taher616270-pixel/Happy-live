import 'package:general/src/core/index.dart';

/// The two-way switch of the charge screens: the first label (0) or the user (1).
/// Plain UI, it knows nothing about who searches the ids.
class UserTypeSwitcherWidget extends StatelessWidget {
  final ValueNotifier<int> userType;

  /// The text key of the first tab.
  final String firstLabel;

  const UserTypeSwitcherWidget({super.key, required this.userType, required this.firstLabel});

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<int>(
      valueListenable: userType,
      builder: (context, selectedIndex, _) {
        return Container(
          padding: context.paddingAll(2.0),
          decoration: BoxDecoration(
            color: ColorManager.transparent,
            borderRadius: 30.radius,
            border: Border.all(
                color: ColorManager.textPrimary.withValues(alpha: 0.8),
                width: 1.5),
          ),
          child: Row(
            children: [
              _TabItem(
                title: firstLabel.tr(),
                isSelected: selectedIndex == 0,
                onTap: () => userType.value = 0,
              ),
              _TabItem(
                title: StringManager.user.tr(),
                isSelected: selectedIndex == 1,
                onTap: () => userType.value = 1,
              ),
            ],
          ),
        );
      },
    );
  }
}

class _TabItem extends StatelessWidget {
  final String title;
  final bool isSelected;
  final VoidCallback onTap;

  const _TabItem({
    required this.title,
    required this.isSelected,
    required this.onTap,
  });

  @override
  Widget build(BuildContext context) {
    return Expanded(
      child: GestureDetector(
        onTap: onTap,
        child: AnimatedContainer(
          duration: const Duration(milliseconds: 250),
          padding: context.paddingSymmetric(vertical: 12.0),
          alignment: Alignment.center,
          decoration: BoxDecoration(
            color: isSelected ? ColorManager.primary : ColorManager.transparent,
            borderRadius: 30.radius,
          ),
          child: TextWidget(
            title,
            style: TextStyle(
              fontWeight: FontWeight.w600,
              color: isSelected
                  ? ColorManager.buttonTextColor
                  : ColorManager.textPrimary.withValues(alpha: 0.5),
            ),
          ),
        ),
      ),
    );
  }
}
