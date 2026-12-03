
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/gift/presentation/supporters/supporters_bloc.dart';
import 'package:general/src/features/gift/presentation/supporters/supporters_event.dart';
import 'package:general/src/features/gift/presentation/supporters/supporters_screen.dart';
import 'package:general/src/features/gift/presentation/supporters/supporters_section.dart';
import 'package:general/src/features/gift/presentation/supporters/supporters_state.dart';

/// The people who sent a user gifts, as a block of his profile: their pictures, and a way to the full list. After the family card (30) and
/// before the couple card (40).
final UserProfileSection giftSupportersProfileSection = UserProfileSection(
  id: 'gift_supporters',
  order: 35,
  feature: 'gift',
  placement: UserProfilePlacement.section,
  builder: (context, userId) => GiftSupportersProfileBlock(userId: userId),
);

class GiftSupportersProfileBlock extends StatefulWidget {
  const GiftSupportersProfileBlock({super.key, required this.userId});

  final String userId;

  @override
  State<GiftSupportersProfileBlock> createState() => _GiftSupportersProfileBlockState();
}

class _GiftSupportersProfileBlockState extends State<GiftSupportersProfileBlock> {
  late final GiftSupportersBloc _bloc = di<GiftSupportersBloc>()..add(GetGiftSupporters(userId: widget.userId));

  @override
  void didUpdateWidget(GiftSupportersProfileBlock old) {
    super.didUpdateWidget(old);
    if (old.userId != widget.userId) _bloc.add(GetGiftSupporters(userId: widget.userId));
  }

  @override
  void dispose() {
    _bloc.close();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<GiftSupportersBloc, GiftSupportersState>(
      bloc: _bloc,
      buildWhen: (prev, curr) => prev.supporters != curr.supporters,
      builder: (context, state) => SupportersBlock(
        supporters: [
          ...?state.supporters?.topUser,
          ...?state.supporters?.otherUsers,
        ],
        onOpenAll: () => Navigator.of(context).push(
          MaterialPageRoute<void>(builder: (_) => SupportersScreen(bloc: _bloc)),
        ),
        onOpenSupporter: (supporter) => Methods().userProfileNavigator(context: context, userId: '${supporter.id}'),
      ),
    );
  }
}
