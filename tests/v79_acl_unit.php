<?php
declare(strict_types=1);
/**
 * آزمونِ بدون دیتابیسِ کنترل دسترسی ۷.۹.
 * اجرا: php tests/v79_acl_unit.php
 * از PDO ساختگی استفاده می‌شود تا نتیجهٔ allow/deny و تقدم مجوز فردی
 * با دیتای مشخص بازتولید شود؛ تست واقعی SQL باید روی محیط staging اجرا شود.
 */
require __DIR__.'/../includes/admin_permissions.php';

class ACLFakeStatement extends PDOStatement {
    private array $rows=[];
    public function __construct(private string $sql, private ACLFakeDB $db) {}
    public function execute(?array $params=null): bool {
        $user=(int)($params[0]??0);
        if (str_contains($this->sql, 'admin_position_permissions ap')) {
            $this->rows=$this->db->activePositions[$user]??false ? array_map(fn($p)=>['permission_key'=>$p],$this->db->positionGrants[$user]??[]) : [];
        } elseif (str_contains($this->sql, 'admin_user_permissions')) {
            $this->rows=$this->db->userGrants[$user]??[];
        } else { throw new RuntimeException('Unrecognized fake SQL: '.$this->sql); }
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,...$args): array {
        if ($mode===PDO::FETCH_COLUMN) return array_column($this->rows,'permission_key');
        return $this->rows;
    }
}
class ACLFakeDB extends PDO {
    public array $activePositions=[],$positionGrants=[],$userGrants=[];
    public function __construct() {}
    public function prepare(string $query, array $options=[]): PDOStatement|false {return new ACLFakeStatement($query,$this);}
}
$tests=0;
function check_acl(bool $value,string $description): void {
    global $tests;
    ++$tests;
    if (!$value) {fwrite(STDERR, "FAIL: $description\n");exit(1);}
}
$db=new ACLFakeDB();
$db->activePositions=[1=>true,2=>false,3=>true,4=>true,5=>true];
$db->positionGrants=[1=>['students','students.create','teachers'],2=>['students','students.create'],3=>['discipline','discipline.add'],4=>['teachers','teachers.edit'],5=>['personnel_attendance','personnel_attendance.record']];
$db->userGrants=[101=>[['permission_key'=>'students.create','is_allowed'=>0]],102=>[['permission_key'=>'students.edit','is_allowed'=>1]],104=>[['permission_key'=>'students.create','is_allowed'=>1]]];
$actor=static fn($id,$pos,$role='teacher')=>['id'=>$id,'position_id'=>$pos,'role'=>$role,'active'=>1];
$a=$actor(100,1);
check_acl(admin_can_access($db,$a,'/school/admin/students.php'),'position view grant');
check_acl(admin_can_operation($db,$a,'students.create'),'position operation grant');
check_acl(!admin_can_operation($db,$a,'students.edit'),'view does not imply edit');
check_acl(!admin_can_access($db,$a,'/school/admin/subjects.php'),'no hidden page grant');
check_acl(admin_authorize_post($db,$a,'/school/admin/students.php',['action'=>'save','id'=>0]),'create allowed');
check_acl(!admin_authorize_post($db,$a,'/school/admin/students.php',['action'=>'save','id'=>7]),'edit forbidden');
check_acl(!admin_authorize_post($db,$a,'/school/admin/students.php',['action'=>'erase','id'=>7]),'unknown action denied');
check_acl(!admin_authorize_post($db,$a,'/school/admin/students.php',['action'=>'toggle','id'=>7]),'toggle denied');
check_acl(!admin_can_access($db,$a,'/school/admin/access_control.php'),'no permission self-delegation');
check_acl(!admin_can_access($db,$a,'/school/admin/discipline_scopes.php'),'discipline grants restricted');
check_acl(!admin_can_access($db,$a,'/school/admin/academic_years.php'),'global year settings restricted');
check_acl(!admin_can_access($db,$a,'/school/admin/data_cleanup.php'),'cleanup restricted');
check_acl(!admin_can_access($db,$a,'/school/admin/student_login_settings.php'),'login settings restricted');
check_acl(!admin_can_access($db,$a,'/school/admin/legacy_sessions.php'),'legacy linkage restricted');
check_acl(!admin_can_access($db,$a,'/school/admin/personnel_attendance.php'),'no inherited personnel attendance grant');
check_acl(!admin_can_operation($db,$a,'discipline_scopes.grant'),'unknown permission denied');
$b=$actor(101,1);
check_acl(admin_can_access($db,$b,'/school/admin/students.php'),'individual denial does not block page');
check_acl(!admin_can_operation($db,$b,'students.create'),'individual denial overrides position');
$c=$actor(102,2);
check_acl(!admin_can_access($db,$c,'/school/admin/students.php'),'inactive position does not grant page');
check_acl(!admin_can_operation($db,$c,'students.edit'),'action alone without parent page denied');
$d=$actor(103,3);
check_acl(admin_can_operation($db,$d,'discipline.add'),'explicit discipline action with page');
check_acl(admin_authorize_post($db,$d,'/admin/discipline.php',['action'=>'add']),'discipline add accepted');
check_acl(!admin_authorize_post($db,$d,'/admin/discipline.php',['action'=>'void']),'discipline void forbidden');
$e=$actor(105,4);
check_acl(admin_can_operation($db,$e,'teachers.edit'),'staff edit explicitly allowed');
check_acl(!admin_can_operation($db,$e,'teachers.create'),'staff create not implied');
$f=$actor(106,5);
check_acl(admin_authorize_post($db,$f,'/admin/personnel_attendance.php',['target_user_id'=>12]),'subordinate record endpoint op allowed (data scope checked separately)');
check_acl(!admin_authorize_post($db,$f,'/admin/attendance_settings.php',['allow_only_scheduled_day'=>'0']),'settings POST fails closed');
$student=$actor(107,1,'student');
check_acl(!admin_can_access($db,$student,'/admin/students.php'),'student role denied');
check_acl(!admin_can_operation($db,$student,'students.create'),'student role cannot write');
$admin=$actor(1,0,'admin');
check_acl(admin_can_access($db,$admin,'/admin/access_control.php'),'real admin admin page');
check_acl(admin_can_operation($db,$admin,'unknown.operation'),'real admin bypasses delegated catalog (controller still validates action)');
check_acl(admin_authorize_post($db,$admin,'/admin/academic_years.php',['action'=>'current']),'real admin year settings');
foreach ([
  ['students.php',['action'=>'save','id'=>0],'students.create'],
  ['students.php',['action'=>'save','id'=>8],'students.edit'],
  ['student_accounts.php',['action'=>'reset','student_id'=>1],null],
  ['teachers.php',['action'=>'toggle','id'=>8],'teachers.toggle'],
  ['assignments.php',['action'=>'delete_assignment','id'=>6],'assignments.delete'],
  ['program_profile.php',['action'=>'remove_subject','mapping_id'=>2],'programs.remove'],
  ['import.php',['kind'=>'personnel'],null],
  ['import.php',['kind'=>'students'],'import.students'],
  ['discipline_scopes.php',['action'=>'grant'],null],
  ['teacher_profile.php',['action'=>'save'],null],
  ['legacy_sessions.php',['legacy_id'=>1],null],
] as [$page,$post,$expect]) {
    check_acl(admin_operation_for_request('/admin/'.$page,$post)===$expect,'request mapping '.$page.' '.$expect);
}
foreach (admin_operation_catalog() as $key=>$info) {
    check_acl(strlen($key)<=60,'permission key fits DB '.$key);
    check_acl(isset(admin_permission_catalog()[$info[0]]),'operation has delegated parent page '.$key);
}
echo "PASS: $tests ACL assertions (no database needed)\n";
