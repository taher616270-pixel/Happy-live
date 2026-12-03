import 'package:general/src/core/index.dart';

class ChatsSearchBar extends StatelessWidget {
  const ChatsSearchBar({
    super.key,
    required this.controller,
    required this.onChanged,
    this.focusNode,
  });

  final TextEditingController controller;
  final ValueChanged<String> onChanged;
  final FocusNode? focusNode;

  @override
  Widget build(BuildContext context) {
    return AppSearchField(controller: controller, focusNode: focusNode, onChanged: onChanged, overHeader: true);
  }
}
