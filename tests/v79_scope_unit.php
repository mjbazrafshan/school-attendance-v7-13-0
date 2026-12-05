<?php
declare(strict_types=1);
/** تست مستقل زنجیره مدیر و مسیرهای حساس (بدون اتصال دیتابیس). */
require __DIR__.'/../includes/personnel_attendance_helpers.php';
class ScopeStmt extends PDOStatement {
    private mixed $row=false;
    public function __construct(private ScopeDB $db){}
    public function execute(?array $params=null):bool {
        $id=(int)($params[0]??0);
        $this->row=array_key_exists($id,$this->db->managers)?['manager_user_id'=>$this->db->managers[$id]]:false;
        return true;
    }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $orientation=PDO::FETCH_ORI_NEXT,int $offset=0):array|false {return $this->row;}
}
class ScopeDB extends PDO {
    public array $managers=[];
    public function __construct(){}
    public function prepare(string $query,array $options=[]):PDOStatement|false {
        if(!str_contains($query,'manager_user_id'))throw new RuntimeException('Unexpected SQL');
        return new ScopeStmt($this);
    }
}
$pdo=new ScopeDB;
$pdo->managers=[10=>5,11=>10,12=>33,14=>15,15=>14,5=>null];
$checks=[
    [5,10,true,'direct subordinate'],
    [5,11,true,'indirect subordinate'],
    [5,12,false,'unrelated person'],
    [5,5,false,'self rejected'],
    [14,14,false,'self rejected despite cycle'],
    [5,14,false,'cycle does not create false grant'],
    [5,99,false,'missing profile denied'],
];
foreach($checks as [$actor,$target,$expected,$label]){
    if(personnel_is_subordinate_for_update($pdo,$actor,$target)!==$expected){fwrite(STDERR,"FAIL: $label\n");exit(1);}
}
$root=dirname(__DIR__);
$people=file_get_contents($root.'/admin/personnel_attendance.php');
$scopes=file_get_contents($root.'/admin/discipline_scopes.php');
$staff=file_get_contents($root.'/admin/teachers.php');
$common=file_get_contents($root.'/includes/app.php');
if(!str_contains($people,"$".'isRealAdmin?\'admin\':\'teacher\'')){
    // Must not always pass 'admin' to service.
    if(!str_contains($people,"?\x27admin\x27:\x27teacher\x27")) {
        fwrite(STDERR, "FAIL: real role missing\n");
        exit(1);
    }
}
if(!str_contains($scopes,'require_real_admin();')) {
    fwrite(STDERR, "FAIL: discipline scope delegation\n");
    exit(1);
}
if(!str_contains($staff,'$managerId!==$oldManager')) {
    fwrite(STDERR, "FAIL: org hierarchy edit guard\n");
    exit(1);
}
if(!str_contains($common,'admin_authorize_post(')) {
    fwrite(STDERR, "FAIL: operation guard absent\n");
    exit(1);
}
if(!str_contains($people,'personnel_descendants(')) {
    fwrite(STDERR, "FAIL: personnel GET scope absent\n");
    exit(1);
}
echo 'PASS: '.(count($checks)+5)." ACL scope assertions (without MySQL)\n";
