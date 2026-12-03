import 'dart:convert';

import 'package:general/src/core/index.dart';
import 'package:general/src/features/wallet/presentation/bloc/my_store/my_store_bloc.dart';
import 'package:general/src/features/wallet/wallet_strings.dart';

/// What the app's own server pages shown in a web view say about a payment or an order form
/// (a `<pre>` JSON block): the wallet shows the result and refreshes the balance.
/// Installed on `WebViewBridge.pageResult` by `WalletModule`.
bool showWebRechargeResult(BuildContext context, String url, String html) {
  if (url.contains('${EndPoints.domainURL}/forms')) {
    _handleFormResult(context, html);
  } else {
    _handleTrxValue(context, html);
  }
  return true;
}

/// Top-level function for compute() — parses HTML content and extracts
/// the JSON payload from a <pre> block, off the main isolate.
Map<String, dynamic>? _parsePreBlockJson(String htmlContent) {
  final decoded = json.decode(htmlContent);
  final regex = RegExp(r'<pre[^>]*>(.*?)<\/pre>', dotAll: true);
  final match = regex.firstMatch(decoded);
  if (match == null) return null;
  return json.decode(match.group(1)!) as Map<String, dynamic>;
}

void _handleTrxValue(BuildContext context, String htmlContent) async {
  final data = await compute(_parsePreBlockJson, htmlContent);

  if (data != null) {
    Methods.printLog("DATA ===> $data");
    final status = data['status'] as bool?;
    final trx = data['trx'] as String?;
    final pending = data['pending'] as bool?;

    try {
      if (status != null && status == false) {
        context.popRoute();
        Methods.printLog("❌ STATUS FOUND ===> $status");
        Methods.printLog("❌ TRX FOUND ===> $trx");
        final dialogContext = SafeNavigator.context;
        if (dialogContext == null) return;
        AppDialog.open(
          context: dialogContext,
          builder: (context) => AppDialog.animated(
            title: '',
            titleDivider: false,
            cancelText: StringManager.ok.tr(),
            isHideConfirm: true,
            isUpdateDialog: true,
            child: Column(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                Container(
                  padding: context.paddingAll(10),
                  decoration: BoxDecoration(
                    color: AppRole.danger,
                    borderRadius: 60.radius,
                  ),
                  child: Icon(
                    Icons.close,
                    color: AppRole.onDark,
                    size: 40.h,
                  ),
                ),
                10.hBox,
                TextWidget(
                  WalletStrings.operationFailed.tr(),
                  style: context.bodyMedium
                      .size(16)
                      .w600
                      .colorExt(ColorManager.textPrimary),
                  textAlign: TextAlign.center,
                ),
                5.hBox,
                TextWidget(
                  '${WalletStrings.operationNumber.tr()}: $trx',
                  style:
                      context.bodyMedium.size(14).colorExt(ColorManager.textPrimary),
                  textAlign: TextAlign.center,
                ),
              ],
            ),
          ),
        );
        return;
      }
      if (status != null && status == true) {
        context.popRoute();
        if (pending != null && pending == true) {
          Methods.printLog("⏳ PAYMENT PENDING ===> $status");
          Methods.printLog("⏳ TRX FOUND ===> $trx");
          final dialogContext = SafeNavigator.context;
          if (dialogContext == null) return;
          AppDialog.open(
            context: dialogContext,
            builder: (context) => AppDialog.animated(
              title: '',
              titleDivider: false,
              cancelText: StringManager.ok.tr(),
              isHideConfirm: true,
              isUpdateDialog: true,
              child: Column(
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  Container(
                    padding: context.paddingAll(10),
                    decoration: BoxDecoration(
                      color: AppRole.warning,
                      borderRadius: 60.radius,
                    ),
                    child: Icon(
                      Icons.hourglass_empty,
                      color: ColorManager.inkOn(AppRole.warning),
                      size: 40.h,
                    ),
                  ),
                  10.hBox,
                  TextWidget(
                    WalletStrings.paymentPending,
                    style: context.bodyMedium
                        .size(16)
                        .w600
                        .colorExt(ColorManager.textPrimary),
                    textAlign: TextAlign.center,
                  ),
                  5.hBox,
                  TextWidget(
                    '${WalletStrings.operationNumber.tr()}: $trx',
                    style: context.bodyMedium
                        .size(14)
                        .colorExt(ColorManager.textPrimary),
                    textAlign: TextAlign.center,
                  ),
                ],
              ),
            ),
          );
          return;
        }

        if (trx != null && trx.isNotEmpty) {
          Methods.printLog("✅ STATUS FOUND ===> $status");
          Methods.printLog("✅ TRX FOUND ===> $trx");

          di<MyStoreBloc>().add(const GetMyStoreEvent(isLoading: false));
          final dialogContext = SafeNavigator.context;
          if (dialogContext == null) return;
          AppDialog.open(
            context: dialogContext,
            builder: (context) => AppDialog.animated(
              title: '',
              titleDivider: false,
              cancelText: StringManager.ok.tr(),
              isHideConfirm: true,
              isUpdateDialog: true,
              child: Column(
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  Container(
                    padding: context.paddingAll(10),
                    decoration: BoxDecoration(
                      color: AppRole.success,
                      borderRadius: 60.radius,
                    ),
                    child: Icon(
                      Icons.check,
                      color: ColorManager.inkOn(AppRole.success),
                      size: 40.h,
                    ),
                  ),
                  10.hBox,
                  TextWidget(
                    StringManager.success.tr(),
                    style: context.bodyMedium
                        .size(16)
                        .w600
                        .colorExt(ColorManager.textPrimary),
                    textAlign: TextAlign.center,
                  ),
                  5.hBox,
                  TextWidget(
                    '${WalletStrings.operationNumber.tr()}: $trx',
                    style: context.bodyMedium
                        .size(14)
                        .colorExt(ColorManager.textPrimary),
                    textAlign: TextAlign.center,
                  ),
                ],
              ),
            ),
          );
        }
        return;
      }
    } catch (error) {
      Methods.printLog("❌ JSON decode error: $error");
    }
  } else {
    Methods.printLog("❌ No <pre> block found.");
  }
}

void _handleFormResult(BuildContext context, String htmlContent) async {
  final data = await compute(_parsePreBlockJson, htmlContent);

  if (data != null) {
    Methods.printLog("data from forms ===> $data");

    final bool success = data['success'] ?? false;
    final String message = data['message'] ?? '';
    final dynamic orderId = data['data']?['order_id'];
    try {
      context.popRoute();

      if (!success) {
        Methods.printLog("❌ FORM FAILED");
        final dialogContext = SafeNavigator.context;
        if (dialogContext == null) return;
        AppDialog.open(
          context: dialogContext,
          builder: (context) => AppDialog.animated(
            title: '',
            titleDivider: false,
            cancelText: StringManager.ok.tr(),
            isHideConfirm: true,
            isUpdateDialog: true,
            child: Column(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                Container(
                  padding: context.paddingAll(10),
                  decoration: BoxDecoration(
                    color: AppRole.danger,
                    borderRadius: 60.radius,
                  ),
                  child:
                      Icon(Icons.close, color: AppRole.onDark, size: 40.h),
                ),
                10.hBox,
                TextWidget(
                  message.isNotEmpty
                      ? message
                      : WalletStrings.operationFailed.tr(),
                  style: context.bodyMedium
                      .size(16)
                      .w600
                      .colorExt(ColorManager.textPrimary),
                  textAlign: TextAlign.center,
                ),
              ],
            ),
          ),
        );
        return;
      }

      Methods.printLog("✅ FORM SUCCESS — ORDER ID: $orderId");

      final dialogContext = SafeNavigator.context;
      if (dialogContext == null) return;
      AppDialog.open(
        context: dialogContext,
        builder: (context) => AppDialog.animated(
          title: '',
          titleDivider: false,
          cancelText: StringManager.ok.tr(),
          isHideConfirm: true,
          isUpdateDialog: true,
          child: Column(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              Container(
                padding: context.paddingAll(10),
                decoration: BoxDecoration(
                  color: AppRole.warning,
                  borderRadius: 60.radius,
                ),
                child: Icon(Icons.hourglass_empty,
                    color: ColorManager.inkOn(AppRole.warning), size: 40.h),
              ),
              10.hBox,
              TextWidget(
                message,
                style: context.bodyMedium
                    .size(16)
                    .w600
                    .colorExt(ColorManager.textPrimary),
                textAlign: TextAlign.center,
              ),
              if (orderId != null) ...[
                5.hBox,
                TextWidget(
                  WalletStrings.orderIdWithValue
                      .tr(namedArgs: {'id': '$orderId'}),
                  isTranslate: false,
                  style:
                      context.bodyMedium.size(14).colorExt(ColorManager.textPrimary),
                  textAlign: TextAlign.center,
                ),
              ],
            ],
          ),
        ),
      );
    } catch (error) {
      Methods.printLog("❌ JSON Parse Error: $error");
    }
  }
}
