import 'package:general/src/core/index.dart';
import 'package:general/src/features/family/family.dart';

class ReportFamilyParameter {
  final int familyId;
  final String reason;
  const ReportFamilyParameter({required this.familyId, required this.reason});
}

class ReportFamilyUC extends UseCaseWithParams<String, ReportFamilyParameter> {
  final BaseFamilyRepository baseFamilyRepository;
  const ReportFamilyUC({required this.baseFamilyRepository});
  @override
  ResultFuture<String> call(ReportFamilyParameter params) async {
    return await baseFamilyRepository.reportFamily(familyId: params.familyId, reason: params.reason);
  }
}
