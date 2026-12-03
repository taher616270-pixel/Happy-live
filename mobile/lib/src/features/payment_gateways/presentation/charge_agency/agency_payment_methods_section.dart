import 'dart:io';

import 'package:general/src/core/index.dart';
import 'package:general/src/features/payment_gateways/charge_agency_strings.dart';
import 'package:general/src/features/payment_gateways/data/remotely_data_source/charge_agency_remote_data_source.dart';
import 'package:general/src/features/payment_gateways/domain/entity/agency_payment_method_entity.dart';

/// What a user who buys from an agent sees: his payment methods as cards (the picture and the agent's own name). Nothing here is editable.
class AgencyPaymentMethodsView extends StatelessWidget {
  const AgencyPaymentMethodsView({super.key, required this.methods, this.showTitle = true});

  final List<AgencyPaymentMethodEntity> methods;

  /// A screen that already titles the card passes false.
  final bool showTitle;

  @override
  Widget build(BuildContext context) {
    if (methods.isEmpty) return const SizedBox.shrink();
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        if (showTitle) ...[
          TextWidget(ChargeAgencyStrings.paymentMethodsOfAgent.tr(), style: context.titleMedium.w700.colorExt(AppRole.textPrimary)),
          AppSpace.sm.hBox,
        ],
        Wrap(
          spacing: AppSpace.sm.w,
          runSpacing: AppSpace.sm.h,
          children: [for (final m in methods) AgencyPaymentMethodCard(method: m)],
        ),
      ],
    );
  }
}

/// The small row of a list card (the agents list, the search): up to four pictures of the agent's methods, rounded squares, and a count for the rest.
class AgencyPaymentMethodsStrip extends StatelessWidget {
  const AgencyPaymentMethodsStrip({super.key, required this.methods, this.shown = 4});

  final List<AgencyPaymentMethodEntity> methods;
  final int shown;

  @override
  Widget build(BuildContext context) {
    if (methods.isEmpty) return const SizedBox.shrink();
    final first = methods.take(shown).toList();
    return Wrap(
      spacing: AppSpace.xs.w,
      runSpacing: AppSpace.xs.h,
      crossAxisAlignment: WrapCrossAlignment.center,
      children: [
        for (final m in first) EntityImage(image: EndPoints.getImage(m.image), size: AppSize.iconSm.w * 1.4, name: m.name, boxFit: BoxFit.contain),
        if (methods.length > first.length) AppChip(label: '+${methods.length - first.length}'),
      ],
    );
  }
}

/// One method as a card: a square picture with rounded corners and the name under it.
class AgencyPaymentMethodCard extends StatelessWidget {
  const AgencyPaymentMethodCard({super.key, required this.method});

  final AgencyPaymentMethodEntity method;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: AppSize.avatarLg.w + AppSpace.lg.w * 2,
      padding: EdgeInsets.all(AppSpace.sm.w),
      decoration: BoxDecoration(
        color: AppRole.surface,
        border: Border.all(color: AppRole.border),
        borderRadius: BorderRadius.circular(AppRadius.md.r),
      ),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          EntityImage(image: EndPoints.getImage(method.image), size: AppSize.avatarMd.w, name: method.name, boxFit: BoxFit.contain),
          AppSpace.xs.hBox,
          TextWidget(method.name, isTranslate: false, maxLines: 2, textAlign: TextAlign.center, overflow: TextOverflow.ellipsis, style: context.bodySmall.w600.colorExt(AppRole.textPrimary)),
        ],
      ),
    );
  }
}

/// The agent's own list: add, edit, delete and order his payment methods. The server takes the agency from the signed-in user.
class AgencyPaymentMethodsEditor extends StatefulWidget {
  const AgencyPaymentMethodsEditor({super.key, this.source, this.pickImage});

  /// The most characters a method name takes (the server refuses more).
  static const int maxName = 80;

  /// Where the methods are read and written; the app's own data source unless a test hands another.
  final BaseChargeAgencyRemoteDataSource? source;

  /// Picks a picture from the gallery (null when none was picked); the gallery unless a test hands another.
  final Future<File?> Function()? pickImage;

  @override
  State<AgencyPaymentMethodsEditor> createState() => _AgencyPaymentMethodsEditorState();
}

class _AgencyPaymentMethodsEditorState extends State<AgencyPaymentMethodsEditor> {
  late final BaseChargeAgencyRemoteDataSource _source = widget.source ?? di<BaseChargeAgencyRemoteDataSource>();
  List<AgencyPaymentMethodEntity> _methods = const [];
  bool _loading = true;
  bool _failed = false;
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    _reload();
  }

  Future<void> _reload() async {
    try {
      final list = await _source.fetchAgencyPaymentMethods();
      if (mounted) setState(() {
        _methods = list;
        _failed = false;
      });
    } catch (_) {
      // a failed read is never drawn as "none yet": the list stays what it was and the screen says it could not load, with a retry
      if (mounted) setState(() => _failed = true);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _run(Future<void> Function() action) async {
    if (_busy) return;
    setState(() => _busy = true);
    try {
      await action();
      await _reload();
    } catch (_) {
      if (mounted) AppToast.error(context, StringManager.someThingWentWrong.tr());
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<File?> _fromGallery() async {
    final x = await ImagePicker().pickImage(source: ImageSource.gallery, imageQuality: 85);
    return x == null ? null : File(x.path);
  }

  void _openForm({AgencyPaymentMethodEntity? method}) {
    final name = TextEditingController(text: method?.name ?? '');
    File? picked;
    AppDialog.open(
      context: context,
      builder: (dialogContext) => StatefulBuilder(
        builder: (context, setLocal) {
          Future<void> pick() async {
            final file = await (widget.pickImage?.call() ?? _fromGallery());
            if (file != null) setLocal(() => picked = file);
          }

          return AppDialog.animated(
          title: (method == null ? ChargeAgencyStrings.addPaymentMethod : ChargeAgencyStrings.editPaymentMethod).tr(),
          onTap: () {
            final text = name.text.trim();
            if (text.isEmpty) {
              AppToast.error(context, ChargeAgencyStrings.paymentMethodNameRequired.tr());
              return;
            }
            if (method == null && picked == null) {
              AppToast.error(context, ChargeAgencyStrings.paymentMethodImageRequired.tr());
              return;
            }
            final file = picked;
            Navigator.pop(dialogContext);
            _run(() => method == null ? _source.addAgencyPaymentMethod(name: text, image: file!) : _source.editAgencyPaymentMethod(id: method.id, name: text, image: file));
          },
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              GestureDetector(
                onTap: pick,
                child: picked != null
                    ? ClipRRect(
                        borderRadius: BorderRadius.circular(AppSize.avatarLg.w * AppRadius.entityRatio),
                        child: Image.file(picked!, width: AppSize.avatarLg.w, height: AppSize.avatarLg.w, fit: BoxFit.cover),
                      )
                    : EntityImage(image: method == null ? '' : EndPoints.getImage(method.image), size: AppSize.avatarLg.w, name: method?.name ?? ''),
              ),
              AppSpace.sm.hBox,
              GestureDetector(
                onTap: pick,
                child: const AppChip(label: ChargeAgencyStrings.paymentMethodImage, translate: true, icon: Icons.photo_outlined),
              ),
              AppSpace.md.hBox,
              AppTextField.styled(
                ChargeAgencyStrings.paymentMethodName.tr(),
                controller: name,
                inputFormatters: [LengthLimitingTextInputFormatter(AgencyPaymentMethodsEditor.maxName)],
                fillColor: AppRole.textPrimary.withValues(alpha: 0.1),
                contentPadding: context.paddingSymmetric(horizontal: 20),
                textColor: ColorManager.textPrimary,
              ),
            ],
          ),
        );
        },
      ),
    );
  }

  void _confirmDelete(AgencyPaymentMethodEntity method) {
    AppDialog.open(
      context: context,
      builder: (dialogContext) => AppDialog.animated(
        title: ChargeAgencyStrings.deletePaymentMethodAsk.tr(),
        description: method.name,
        onTap: () {
          Navigator.pop(dialogContext);
          _run(() => _source.removeAgencyPaymentMethod(method.id));
        },
      ),
    );
  }

  void _move(int index, int by) {
    final target = index + by;
    final ids = _methods.map((m) => m.id).toList();
    final id = ids.removeAt(index);
    ids.insert(target, id);
    _run(() => _source.reorderAgencyPaymentMethods(ids));
  }

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          children: [
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  TextWidget(ChargeAgencyStrings.myPaymentMethods.tr(), style: context.titleMedium.w700.colorExt(AppRole.textPrimary)),
                  TextWidget(ChargeAgencyStrings.myPaymentMethodsHint.tr(), style: context.bodySmall.colorExt(AppRole.textSecondary)),
                ],
              ),
            ),
            GestureDetector(
              onTap: _busy ? null : () => _openForm(),
              child: const AppChip(label: ChargeAgencyStrings.addPaymentMethod, translate: true, icon: Icons.add, tone: AppChipTone.accent),
            ),
          ],
        ),
        AppSpace.md.hBox,
        if (_loading)
          const Center(child: AppLoading.inline())
        else if (_failed && _methods.isEmpty)
          Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              TextWidget(ChargeAgencyStrings.paymentMethodsLoadFailed.tr(), style: context.bodyMedium.colorExt(AppRole.textSecondary)),
              AppSpace.sm.hBox,
              GestureDetector(
                onTap: () {
                  setState(() => _loading = true);
                  _reload();
                },
                child: const AppChip(label: ChargeAgencyStrings.retry, translate: true, icon: Icons.refresh),
              ),
            ],
          )
        else if (_methods.isEmpty)
          TextWidget(ChargeAgencyStrings.noPaymentMethodsYet.tr(), style: context.bodyMedium.colorExt(AppRole.textSecondary))
        else
          for (var i = 0; i < _methods.length; i++)
            Padding(
              padding: EdgeInsets.only(bottom: AppSpace.sm.h),
              child: _MethodRow(
                method: _methods[i],
                onEdit: () => _openForm(method: _methods[i]),
                onDelete: () => _confirmDelete(_methods[i]),
                onUp: i == 0 ? null : () => _move(i, -1),
                onDown: i == _methods.length - 1 ? null : () => _move(i, 1),
              ),
            ),
      ],
    );
  }
}

class _MethodRow extends StatelessWidget {
  const _MethodRow({required this.method, required this.onEdit, required this.onDelete, required this.onUp, required this.onDown});

  final AgencyPaymentMethodEntity method;
  final VoidCallback onEdit;
  final VoidCallback onDelete;
  final VoidCallback? onUp;
  final VoidCallback? onDown;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onEdit,
      borderRadius: BorderRadius.circular(AppRadius.md.r),
      child: Container(
        padding: EdgeInsets.all(AppSpace.sm.w),
        decoration: BoxDecoration(border: Border.all(color: AppRole.border), borderRadius: BorderRadius.circular(AppRadius.md.r)),
        child: Row(
          children: [
            EntityImage(image: EndPoints.getImage(method.image), size: AppSize.rowMin.w, name: method.name, boxFit: BoxFit.contain),
            AppSpace.md.wBox,
            Expanded(child: TextWidget(method.name, isTranslate: false, maxLines: 2, overflow: TextOverflow.ellipsis, style: context.bodyLarge.w600.colorExt(AppRole.textPrimary))),
            AppIconButton(icon: Icons.keyboard_arrow_up, onPressed: onUp, semanticLabel: ChargeAgencyStrings.moveUp.tr()),
            AppIconButton(icon: Icons.keyboard_arrow_down, onPressed: onDown, semanticLabel: ChargeAgencyStrings.moveDown.tr()),
            AppIconButton(icon: Icons.delete_outline, onPressed: onDelete, semanticLabel: StringManager.delete.tr()),
          ],
        ),
      ),
    );
  }
}
