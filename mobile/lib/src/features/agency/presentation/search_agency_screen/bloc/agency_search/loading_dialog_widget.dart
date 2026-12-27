import 'package:general/src/core/index.dart';

void showCustomLoadingDialog(BuildContext context) {
  AppDialog.open(
    context: context,
    barrierDismissible: false,
    barrierColor: ColorManager.transparent,
    builder: (_) => const Center(child: _LoadingDialog()),
  );
}

class _LoadingDialog extends StatelessWidget {
  const _LoadingDialog();

  @override
  Widget build(BuildContext context) {
    return Center(
      child: Container(
        width: 120.w,
        padding: context.paddingAll(17.5),
        decoration: BoxDecoration(
          color: AppRole.coverGlass,
          borderRadius: 8.radius,
        ),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            const AppLoading(),
            15.hBox,
            TextWidget(
              StringManager.loading,
              style: context.bodyMedium.size(14).w600.colorExt(AppRole.onDark),
            ),
          ],
        ),
      ),
    );
  }
}
