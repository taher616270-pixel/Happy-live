


import 'package:general/src/features/moment/moment_strings.dart';
import '../../../../../../core/index.dart';

/// One reportable problem: what the reporter reads, and what the report is
/// filed under.
class MomentProblem {
  const MomentProblem(this.label, this.filedAs);

  /// The English source string; translated where it is drawn.
  final String label;

  /// The value stored in `report_moments.type`.
  final String filedAs;
}

class ProblemType extends StatefulWidget {
  static int seletedMomentProblem = 0;

  /// The label and the value filed with the report used to live in two
  /// parallel arrays read by the same index, so adding or reordering a problem
  /// in one of them would have filed every later report under the wrong
  /// category with nothing on screen to show for it.
  ///
  /// [MomentProblem.filedAs] is Arabic because that is what the column has
  /// held since the table was created, and the panel prints it as free text
  /// (`$grid->column('type')`) — nothing anywhere compares it. It is a stored
  /// vocabulary rather than behaviour: rewriting it here would leave
  /// moderators reading two vocabularies in one list, so it stays until it is
  /// migrated to a language-neutral code together with a backfill of the rows
  /// already filed.
  static const List<MomentProblem> problems = [
    MomentProblem(MomentStrings.porn, "اباحية"),
    MomentProblem(MomentStrings.bullying, "تنمر"),
    MomentProblem(MomentStrings.violence, "عنف"),
    MomentProblem(StringManager.other, "اخري"),
  ];

  const ProblemType({super.key});

  @override
  State<ProblemType> createState() => _ProblemTypeState();
}

class _ProblemTypeState extends State<ProblemType> {
  @override
  Widget build(BuildContext context) {
    return SizedBox(
      height: 35.h,
      child: ListView.builder(
          shrinkWrap: true,
          scrollDirection: Axis.horizontal,
          itemCount: ProblemType.problems.length,
          itemBuilder: (context, index) {
            return GestureDetector(
              onTap: () {
                setState(() {
                  ProblemType.seletedMomentProblem = index;
                });
              },
              child: Container(
                margin:EdgeInsetsDirectional.symmetric(horizontal: AppSpace.md.w),
                padding: EdgeInsetsDirectional.symmetric(horizontal: AppSpace.lg.w, vertical: AppSpace.xs.h),
                decoration: BoxDecoration(
                  borderRadius:BorderRadius.circular(AppRadius.sm.r),
                  border: Border.all(
                    color: ProblemType.seletedMomentProblem!=index?ColorManager.borderStrongColor:ColorManager.transparent
                  ),
                  color: ProblemType.seletedMomentProblem == index
                      ? ColorManager.primary
                      : ColorManager.surfaceCardColor,
                ),
                child: Center(
                  child: Text(ProblemType.problems[index].label.tr(),style: context.bodyMedium.w400.colorExt(ProblemType.seletedMomentProblem!=index?ColorManager.textPrimary:AppRole.onAccent),),
                ),
              ),
            );
          }),
    );
  }
}