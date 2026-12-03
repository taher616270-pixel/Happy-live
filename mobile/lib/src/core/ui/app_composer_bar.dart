import 'package:flutter/services.dart';
import 'package:general/src/core/index.dart';

/// The write box of a chat, WhatsApp style: attach, the field, then the camera and the
/// microphone while the field is empty; once there is text the camera hides and the microphone
/// becomes send in the same place. [extraActions] sit before the field. With [blockedText] the
/// field is replaced by that text (nobody may write here). The bar sends, records and picks nothing:
/// every action is a callback.
class AppComposerBar extends StatefulWidget {
  const AppComposerBar({
    super.key,
    required this.controller,
    this.focusNode,
    this.hint,
    this.onSend,
    this.onMic,
    this.onMicLongPressStart,
    this.onMicLongPressEnd,
    this.onCamera,
    this.onAttach,
    this.attachItems,
    this.extraActions = const [],
    this.replyPreview,
    this.blockedText,
    this.onChanged,
    this.onSubmitted,
    this.maxLength,
    this.inputFormatters,
    this.keyboardType,
    this.textCapitalization = TextCapitalization.sentences,
    this.textInputAction = TextInputAction.newline,
    this.fieldOverride,
    this.attachLabel,
    this.cameraLabel,
    this.sendLabel,
    this.micLabel,
    this.micBuilder,
  });

  final TextEditingController controller;
  final FocusNode? focusNode;
  final String? hint;
  final VoidCallback? onSend;
  final VoidCallback? onMic;
  final VoidCallback? onMicLongPressStart;
  final VoidCallback? onMicLongPressEnd;
  final VoidCallback? onCamera;
  final VoidCallback? onAttach;

  /// Choices of the attach panel. When given, the paperclip opens [AppAttachAnchor] right above itself with these rows
  /// (icon + name) and [onAttach] is called too, if set. Null: the paperclip only calls [onAttach].
  final List<AppAttachItem>? attachItems;
  final List<Widget> extraActions;

  /// Quoted message shown above the field while replying.
  final Widget? replyPreview;

  /// Non-null replaces the field with this text.
  final String? blockedText;
  final ValueChanged<String>? onChanged;
  final ValueChanged<String>? onSubmitted;

  /// Hard cap on the text length; the counter is not drawn.
  final int? maxLength;
  final List<TextInputFormatter>? inputFormatters;
  final TextInputType? keyboardType;
  final TextCapitalization textCapitalization;
  final TextInputAction textInputAction;

  /// Replaces the text field while something else owns the row (a recording box, a preview).
  final Widget? fieldOverride;

  /// Screen-reader names of the buttons. Pass translated text; the send label falls back to the base string.
  final String? attachLabel;
  final String? cameraLabel;
  final String? sendLabel;
  final String? micLabel;

  /// Replaces the microphone button while the field is empty (and during [fieldOverride]), so a
  /// caller can bring its own hold/slide/lock gesture. It wins over [onMic] and the long-press callbacks.
  final WidgetBuilder? micBuilder;

  bool get _hasMic => micBuilder != null || onMic != null || onMicLongPressStart != null;

  @override
  State<AppComposerBar> createState() => _AppComposerBarState();
}

class _AppComposerBarState extends State<AppComposerBar> {
  @override
  void initState() {
    super.initState();
    widget.controller.addListener(_changed);
  }

  @override
  void didUpdateWidget(AppComposerBar old) {
    super.didUpdateWidget(old);
    if (old.controller != widget.controller) {
      old.controller.removeListener(_changed);
      widget.controller.addListener(_changed);
    }
  }

  @override
  void dispose() {
    widget.controller.removeListener(_changed);
    super.dispose();
  }

  void _changed() => setState(() {});

  @override
  Widget build(BuildContext context) {
    if (widget.blockedText != null) {
      return Container(
        key: const ValueKey('composer_blocked'),
        width: double.infinity,
        color: AppRole.surface,
        padding: EdgeInsets.symmetric(vertical: AppSpace.md.h, horizontal: AppSpace.lg.w),
        child: Text(
          widget.blockedText!,
          textAlign: TextAlign.center,
          style: context.bodyMedium.colorExt(AppRole.textSecondary),
        ),
      );
    }
    final bool typing = widget.fieldOverride == null && widget.controller.text.trim().isNotEmpty;
    return Container(
      color: AppRole.surface,
      padding: EdgeInsets.symmetric(horizontal: AppSpace.sm.w, vertical: AppSpace.xs.h),
      child: SafeArea(
        top: false,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            if (widget.replyPreview != null)
              Padding(
                padding: EdgeInsets.only(bottom: AppSpace.xs.h),
                child: widget.replyPreview,
              ),
            Row(
              crossAxisAlignment: CrossAxisAlignment.end,
              children: [
                if (widget.onAttach != null || (widget.attachItems?.isNotEmpty ?? false))
                  AppAttachAnchor(
                    items: widget.attachItems,
                    builder: (context, toggle) => AppIconButton(
                      key: const ValueKey('composer_attach'),
                      icon: Icons.attach_file_rounded,
                      semanticLabel: widget.attachLabel ?? '',
                      onPressed: () {
                        widget.onAttach?.call();
                        toggle();
                      },
                    ),
                  ),
                ...widget.extraActions,
                Expanded(
                  child: widget.fieldOverride ?? Container(
                    padding: EdgeInsets.symmetric(horizontal: AppSpace.md.w),
                    decoration: BoxDecoration(
                      color: AppRole.surfaceSunken,
                      borderRadius: BorderRadius.circular(AppRadius.xl.r),
                    ),
                    child: TextField(
                      controller: widget.controller,
                      focusNode: widget.focusNode,
                      onChanged: widget.onChanged,
                      onSubmitted: widget.onSubmitted,
                      maxLength: widget.maxLength,
                      inputFormatters: widget.inputFormatters,
                      keyboardType: widget.keyboardType,
                      textCapitalization: widget.textCapitalization,
                      minLines: 1,
                      maxLines: 5,
                      textInputAction: widget.textInputAction,
                      style: context.bodyMedium.colorExt(AppRole.textPrimary),
                      cursorColor: AppRole.focusRing,
                      decoration: InputDecoration(
                        // The pill around the field is the only layer: the app theme's filled outline must not draw a second one.
                        filled: false,
                        border: InputBorder.none,
                        enabledBorder: InputBorder.none,
                        focusedBorder: InputBorder.none,
                        disabledBorder: InputBorder.none,
                        errorBorder: InputBorder.none,
                        focusedErrorBorder: InputBorder.none,
                        isDense: true,
                        hintText: widget.hint,
                        counterText: '',
                        hintStyle: context.bodyMedium.colorExt(AppRole.textSecondary),
                        contentPadding: EdgeInsets.symmetric(vertical: AppSpace.md.h),
                      ),
                    ),
                  ),
                ),
                if (!typing && widget.onCamera != null && widget.fieldOverride == null)
                  AppIconButton(
                    key: const ValueKey('composer_camera'),
                    icon: Icons.camera_alt_outlined,
                    semanticLabel: widget.cameraLabel ?? '',
                    onPressed: widget.onCamera,
                  ),
                if (typing && widget.onSend != null)
                  AppIconButton(
                    key: const ValueKey('composer_send'),
                    icon: Icons.send_rounded,
                    semanticLabel: widget.sendLabel ?? StringManager.send.tr(),
                    variant: AppButtonVariant.primary,
                    round: true,
                    onPressed: widget.onSend,
                  )
                else if (!typing && widget.micBuilder != null)
                  KeyedSubtree(key: const ValueKey('composer_mic_slot'), child: widget.micBuilder!(context))
                else if (!typing && widget._hasMic)
                  GestureDetector(
                    onLongPressStart: widget.onMicLongPressStart == null ? null : (_) => widget.onMicLongPressStart!(),
                    onLongPressEnd: widget.onMicLongPressEnd == null ? null : (_) => widget.onMicLongPressEnd!(),
                    child: AppIconButton(
                      key: const ValueKey('composer_mic'),
                      icon: Icons.mic_rounded,
                      semanticLabel: widget.micLabel ?? '',
                      variant: AppButtonVariant.primary,
                      round: true,
                      onPressed: widget.onMic,
                    ),
                  ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}
