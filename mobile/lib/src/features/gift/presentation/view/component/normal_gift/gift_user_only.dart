import 'package:general/src/features/gift/presentation/view/component/normal_gift/gift_users.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/gift/domain/gift_transport.dart';

class GiftUserOnly extends StatefulWidget {
  final String userId;

  /// The sheet's destination. The seat badge is the only thing read from it,
  /// and it is read through [GiftTransport.seatOf] — the row used to
  /// take an `ownerId` it never read while going to the seat kit directly for
  /// the number, so in a place without seats (no seat kit, no seats) it printed a
  /// seat "0" under the recipient.
  final GiftTransport transport;
  final String userImage;
  final String userName;
  final Color selectedBorderColor;

  const GiftUserOnly({
    required this.userId,
    required this.userImage,
    required this.userName,
    required this.transport,
    required this.selectedBorderColor,
    super.key,
  });

  static String userSelected = "";

  @override
  GiftUserOnlyState createState() => GiftUserOnlyState();
}

class GiftUserOnlyState extends State<GiftUserOnly> {
  @override
  void initState() {
    GiftUser.userSelected.value.clear();
    GiftUserOnly.userSelected = widget.userId;
    GiftUser.userSelected.value.putIfAbsent(
      0,
      () => SelectedObject(
        userId: widget.userId,
        selected: true,
        name: widget.userName,
      ),
    );
    super.initState();
  }

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      width: double.infinity,
      child: Container(
        padding: EdgeInsets.only(top: AppSpace.md.h),
        height: 70.h,
        width: MediaQuery.of(context).size.width - 50,
        child: ValueListenableBuilder<Map<int, SelectedObject>>(
          valueListenable: GiftUser.userSelected,
          builder: (context, count, _) {
            final seatNumber = widget.transport.seatOf(widget.userId);
            return ListView.builder(
              shrinkWrap: true,
              scrollDirection: Axis.horizontal,
              itemCount: 1,
              itemBuilder: (context, index) {
                return Stack(
                  children: [
                    Container(
                      margin: const EdgeInsets.all(AppSpace.xs),
                      width: 40.w,
                      height: 40.h,
                      decoration: BoxDecoration(
                        border: Border.all(
                          color: GiftUser.userSelected.value.containsKey(index)
                              ? widget.selectedBorderColor
                              : ColorManager.transparent,
                        ),
                        shape: BoxShape.circle,
                      ),
                      child: ClipOval(
                        child: ImageViewWidget(
                          boxFit: BoxFit.cover,
                          url: widget.userImage,
                          displayName: widget.userName,
                        ),
                      ),
                    ),
                    if (seatNumber != null)
                      Positioned(
                        top: 30.h,
                        left: 13.w,
                        child: Container(
                          width: 20.w,
                          height: 15.h,
                          decoration: BoxDecoration(
                            shape: BoxShape.circle,
                            color: AppRole.onDark,
                          ),
                          child: Center(
                            child: Text(
                              "$seatNumber",
                              style: context.bodySmall
                                  .size(7)
                                  .colorExt(AppRole.textPrimary
                                      .withValues(alpha: 0.60)),
                            ),
                          ),
                        ),
                      )
                  ],
                );
              },
            );
          },
        ),
      ),
    );
  }
}
