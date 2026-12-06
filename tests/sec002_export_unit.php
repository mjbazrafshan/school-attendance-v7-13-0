<?php
/** SEC-002 offline serialization and filesystem checks with synthetic values. */
declare(strict_types=1);

define('STAB001_HELPERS_ONLY', true);
require __DIR__.'/stab001_installation.php';
require_once __DIR__.'/../includes/data_transfer.php';
require_once __DIR__.'/../includes/export_temp_files.php';

foreach (['session_digest', 'identity_digest', 'ip_digest', 'rate_key', 'SESSION_DIGEST'] as $column) {
    stab_check(!transfer_report_column_allowed($column), "sensitive schema column prohibited: $column");
}
foreach (['password_hash', 'passwd', 'secret', 'pepper', 'api_key', 'otp_digest', 'guardian_otp_digest',
    'auth_token', 'session_key', 'auth_version', 'auth_generation', 'recovery_code', 'private_key'] as $column) {
    stab_check(!transfer_report_column_allowed($column), "existing export exclusion retained: $column");
}
foreach (['session_id', 'session_no', 'session_date', 'request_id', 'request_key', 'file_sha256',
    'student_code', 'national_code', 'amount_toman', 'attempts'] as $column) {
    stab_check(transfer_report_column_allowed($column), "operational column remains reportable: $column");
}

function export_test_files(string $directory): array
{
    return array_values(array_diff(scandir($directory), ['.', '..']));
}

function export_test_failure(callable $operation, string $reason): void
{
    try {
        $operation();
    } catch (RuntimeException $error) {
        stab_check($error->getMessage() === $reason, 'controlled failure: '.$reason);
        return;
    }
    throw new RuntimeException('Expected export failure: '.$reason);
}

function export_test_concurrent(string $root): void
{
    [$parent, $child]=stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
    stream_set_timeout($parent,5);
    stream_set_timeout($child,5);
    $pid=pcntl_fork();
    if ($pid===-1) throw new RuntimeException('Cannot fork isolated export test');
    if ($pid===0) {
        fclose($parent);
        $temporary=null;
        $status=1;
        try {
            $temporary=new ExportTempFiles($root,[__DIR__]);
            $path=$temporary->create();
            file_put_contents($path,'child');
            fwrite($child,$path."\n");
            if (fgets($child)==="check\n" && file_get_contents($path)==='child') $status=0;
        } finally {
            $temporary?->cleanup();
            fclose($child);
        }
        exit($status);
    }
    fclose($child);
    try {
        $temporary=new ExportTempFiles($root,[__DIR__]);
        try {
            $path=$temporary->create();
            file_put_contents($path,'parent');
            $other=rtrim((string)fgets($parent),"\n");
            stab_check(is_file($other) && dirname($other)!==dirname($path),'concurrent requests own distinct directories');
        } finally {
            $temporary->cleanup();
        }
        stab_check(!file_exists($path) && file_get_contents($other)==='child','one cleanup preserves the concurrent file');
        fwrite($parent,"check\n");
    } finally {
        fclose($parent);
        pcntl_waitpid($pid,$status);
    }
    stab_check(pcntl_wifexited($status) && pcntl_wexitstatus($status)===0 && !file_exists($other),'both requests clean their resources');
}

/** A test stream backed by the request file. Allow the BOM and two bytes of a row. */
final class Sec002ShortWriteStream
{
    public $context;
    public static string $path;
    public static bool $closed = false;
    private $file;
    private int $remaining = 5;

    public function stream_open(): bool
    {
        $this->file = fopen(self::$path, 'wb');
        return $this->file !== false;
    }

    public function stream_write(string $data): int
    {
        if ($this->remaining === 0) return 0;
        $written = fwrite($this->file, substr($data, 0, $this->remaining));
        $this->remaining -= $written;
        return $written;
    }

    public function stream_close(): void
    {
        self::$closed = fclose($this->file);
    }
}

function export_test_row_write(string $path): void
{
    Sec002ShortWriteStream::$path=$path;
    if (!stream_wrapper_register('sec002short',Sec002ShortWriteStream::class)) {
        throw new RuntimeException('Cannot register synthetic writer');
    }
    try {
        $stream=fopen('sec002short://fixture','wb');
        try {
            csv_export_write($stream,(static function () use ($path): Generator {
                stab_check(file_get_contents($path)==="\xEF\xBB\xBF",'CSV row fault starts only after successful BOM');
                yield ['row-data'];
            })());
            throw new RuntimeException('A short CSV row write reported success');
        } catch (RuntimeException $error) {
            stab_check($error->getMessage()==='Incomplete export write','short CSV row write fails after the BOM');
        } finally {
            fclose($stream);
        }
        stab_check(Sec002ShortWriteStream::$closed,'the short-write file handle was closed');
        stab_check(file_get_contents($path)==="\xEF\xBB\xBFro",'exact partial row bytes were written');
    } finally {
        stream_wrapper_unregister('sec002short');
    }
}

function export_test_identifiers($out, string $csv): void
{
    $originals=['0007','۰۰۰۹','0','24','آزمایش‌۱',"'", "''", '-0007', "'-0007",
        '+0007', '  +0007', "\t0007", "\u{00A0}＠نشان", '=SEC002_LABEL', '@SEC002_LABEL', str_repeat('ن',80)];
    $encoded=array_map('csv_export_identifier',[...$originals,'',null]);
    csv_export_write($out,[$encoded]);
    fflush($out);
    $input=fopen($csv,'rb');
    try {
        stab_check(fread($input,3)==="\xEF\xBB\xBF",'identifier CSV has UTF-8 BOM');
        $row=fgetcsv($input,0,',','"','');
        stab_check(count(array_unique(array_slice($row,0,-2)))===count($originals),'distinct identifiers never collide in generated CSV');
        $decoded=array_map(static fn(string $value): string=>str_starts_with($value,"'")?substr($value,1):$value,$row);
        stab_check($decoded===[...$originals,'',''],'decoding raw CSV restores the exact identifier bytes');
        stab_check(array_slice($row,0,5)===array_slice($originals,0,5)
            && array_slice($row,5,4)===["''","'''","'-0007","''-0007"]
            && $row[13]==="'=SEC002_LABEL" && $row[14]==="'@SEC002_LABEL",'raw identifier fields preserve ordinary values and escape the marker and sensitive values');
    } finally {
        fclose($input);
    }
}

function export_test_parent_and_identity(string $root): void
{
    $shared=$root.'/shared';
    mkdir($shared,0700);
    chmod($shared,0777);
    export_test_failure(fn()=>new ExportTempFiles($shared,[__DIR__]),'Untrusted export temporary parent');
    stab_check(export_test_files($shared)===[],'unsafe shared parent receives no request resources');
    $nested=$shared.'/private';
    mkdir($nested,0700);
    export_test_failure(fn()=>new ExportTempFiles($nested,[__DIR__]),'Untrusted export temporary parent');
    rmdir($nested);
    chmod($shared,01777);
    $temporary=new ExportTempFiles($shared,[__DIR__]);
    try {
        $path=$temporary->create();
        stab_check(is_file($path),'OS-protected sticky parent supports private request files');
    } finally {
        $temporary->cleanup();
    }
    stab_check(export_test_files($shared)===[],'request resources removed under the sticky parent');
    $alias=$root.'/sticky_alias';
    symlink($shared,$alias);
    export_test_failure(fn()=>new ExportTempFiles($alias,[__DIR__]),'Untrusted export temporary parent');
    export_test_failure(fn()=>new ExportTempFiles($alias.'/../shared',[__DIR__]),'Untrusted export temporary parent');

    $oldLog=ini_set('error_log',$root.'/identity.log');
    try {
        $temporary=new ExportTempFiles($root,[__DIR__]);
        $path=$temporary->create();
        $directory=dirname($path);
        rename($path,$directory.'/original');
        file_put_contents($path,'unrelated replacement');
        $temporary->cleanup();
        stab_check(is_file($path) && file_get_contents($path)==='unrelated replacement','cleanup preserves a file of unexpected identity');
        stab_check(is_file($directory.'/original'),'cleanup leaves the detached fixture alone');
        stab_remove_tree($directory);

        $temporary=new ExportTempFiles($root,[__DIR__]);
        $path=$temporary->create();
        $directory=dirname($path);
        rename($directory,$directory.'-original');
        mkdir($directory,0700);
        file_put_contents($path,'unrelated directory content');
        export_test_failure(fn()=>$temporary->create(),'Export temporary directory identity changed');
        $temporary->cleanup();
        stab_check(file_get_contents($path)==='unrelated directory content','cleanup preserves a directory of unexpected identity');
        stab_check(is_file($directory.'-original/'.basename($path)),'cleanup leaves the detached directory alone');
        stab_check(str_contains(file_get_contents($root.'/identity.log'),'identity changed during cleanup')
            && !str_contains(file_get_contents($root.'/identity.log'),$root),'identity failures are logged without paths');
    } finally {
        ini_set('error_log',$oldLog);
    }
}

$root=sys_get_temp_dir().'/sec002_unit_'.bin2hex(random_bytes(8));
if (!mkdir($root,0700)) throw new RuntimeException('Cannot create disposable export test directory');
try {
    file_put_contents($root.'/unrelated','outside request');
    $baseline=export_test_files($root);
    $temporary=new ExportTempFiles($root,[__DIR__]);
    try {
        $csv=$temporary->create();
        $identifierCsv=$temporary->create();
        $archive=$temporary->create();
        $identifierOut=fopen($identifierCsv,'wb');
        try {
            export_test_identifiers($identifierOut,$identifierCsv);
        } finally {
            fclose($identifierOut);
        }
        stab_check(dirname($csv)===dirname($archive) && dirname(dirname($csv))===realpath($root),'files belong to a directory outside webroot');
        stab_check((fileperms(dirname($csv))&0777)===0700 && (fileperms($csv)&0777)===0600
            && (fileperms($archive)&0777)===0600 && fileowner($csv)===posix_geteuid()
            && fileowner($archive)===posix_geteuid() && fileowner(dirname($csv))===posix_geteuid(),'request file and directory modes and owner');
        $literal=[
            'متن فارسی','Latin text','0007','۰۰۰۹',"الف, \"ب\"", "first\nsecond", 'backslash\\"quote',
            '', null, '2026-01-02',
        ];
        $sensitive=[
            '=SEC002_TEXT','+SEC002_TEXT','-23','@SEC002_TEXT',"  @SEC002_TEXT","\tLabel",
            "\x01+SEC002_TEXT"," \r\nLabel","\u{00A0}\u{200B}=SEC002_TEXT","\u{FEFF}＠SEC002_TEXT",
        ];
        $values=[
            ...array_map('csv_export_text',$literal), ...array_map('csv_export_text',$sensitive),
            csv_export_number(0), csv_export_number(12), csv_export_number(-12), csv_export_number('9007199254740993'),
            transfer_csv_cell('-3.50','decimal'), transfer_csv_cell(null,'int'),
        ];
        $out=fopen($csv,'wb');
        try {
            csv_export_write($out,[$values,['short']]);
        } finally {
            fclose($out);
        }

        $in=fopen($csv,'rb');
        try {
            stab_check(fread($in,3)==="\xEF\xBB\xBF",'CSV has a UTF-8 BOM');
            $row=fgetcsv($in,0,',','"','');
            stab_check(array_slice($row,0,10)===array_map(static fn($v)=>$v??'',$literal),'CSV round-trips ordinary Persian and Latin, identifiers, quotes, line breaks, NULL and dates');
            stab_check(array_slice($row,10,count($sensitive))===array_map(static fn($v)=>"'".$v,$sensitive),'control and Unicode prefixes in untrusted text are protected');
            stab_check(array_slice($row,-6)===['0','12','-12','9007199254740993','-3.50',''],'exact signed numeric, zero and nullable values');
            stab_check(fgetcsv($in,0,',','"','')===['short'] && fgetcsv($in,0,',','"','')===false,'shorter second row has no stale bytes');
        } finally {
            fclose($in);
        }
        transfer_zip_store(['synthetic.csv'=>$csv],$archive);
        $length=filesize($archive);
        ob_start();
        try {
            export_stream_zip($archive,$length);
            $bytes=ob_get_contents();
        } finally {
            ob_end_clean();
        }
        stab_check(strlen($bytes)===$length && str_starts_with($bytes,"PK\x03\x04"),'ZIP stream returns the expected byte length');
    } finally {
        $temporary->cleanup();
    }
    stab_check(export_test_files($root)===$baseline && file_get_contents($root.'/unrelated')==='outside request','successful stream cleanup preserves unrelated files');

    $previousLog=ini_set('error_log',$root.'/errors.log');
    foreach (['partial create','CSV BOM write','CSV row write','ZIP generation','download','exception'] as $failure) {
        $temporary=new ExportTempFiles($root,[__DIR__]);
        $path=$temporary->create();
        $directory=dirname($path);
        stab_check(is_file($path),'owned file exists before '.$failure);
        try {
            switch ($failure) {
                case 'partial create':
                    $foreign=$directory.'/1';
                    file_put_contents($foreign,'not owned');
                    export_test_failure(fn()=>$temporary->create(),'Cannot create private export file');
                    break;
                case 'CSV BOM write':
                    file_put_contents($path,'read only stream');
                    $readOnly=fopen($path,'rb');
                    try {
                        export_test_failure(fn()=>csv_export_write($readOnly,[['text']]),'Incomplete export write');
                    } finally {
                        fclose($readOnly);
                    }
                    break;
                case 'CSV row write':
                    export_test_row_write($path);
                    break;
                case 'ZIP generation':
                    $archive=$temporary->create();
                    export_test_failure(fn()=>transfer_zip_store(['valid.csv'=>$path,'missing.csv'=>$directory.'/missing'],$archive),'Cannot inspect ZIP entry');
                    stab_check(filesize($archive)>0,'incomplete archive exists before cleanup');
                    break;
                case 'download':
                    file_put_contents($path,'truncated response');
                    ob_start();
                    try {
                        export_test_failure(fn()=>export_stream_zip($path,30),'ZIP download interrupted');
                        stab_check(str_starts_with(ob_get_contents(),'truncated response'),'partial response was streamed before failure');
                    } finally {
                        ob_end_clean();
                    }
                    break;
                case 'exception':
                    throw new LogicException('Controlled export exception');
            }
        } catch (LogicException $error) {
            stab_check($failure==='exception' && $error->getMessage()==='Controlled export exception','controlled exception propagated');
        } finally {
            $temporary->cleanup();
        }
        if ($failure==='partial create') {
            stab_check(file_get_contents($foreign)==='not owned','failed exclusive creation preserves the unrelated file');
            unlink($foreign);
            rmdir($directory);
            $log=file_get_contents($root.'/errors.log');
            stab_check(str_contains($log,'Export temporary directory cleanup failed.') && !str_contains($log,$root),
                'cleanup failure is logged without exposing the private path');
            unlink($root.'/errors.log');
        }
        stab_check(!file_exists($path) && export_test_files($root)===$baseline,'filesystem restored after '.$failure);
    }
    ini_set('error_log',$previousLog);
    export_test_failure(fn()=>new ExportTempFiles($root,[$root]),'Export temporary storage must be outside the webroot');
    mkdir($root.'/public',0700);
    mkdir($root.'/public/tmp',0700);
    symlink($root.'/public/tmp',$root.'/linked');
    export_test_failure(fn()=>new ExportTempFiles($root.'/public/tmp',[$root.'/public']),'Export temporary storage must be outside the webroot');
    export_test_failure(fn()=>new ExportTempFiles($root.'/linked',[$root.'/public']),'Untrusted export temporary parent');
    export_test_parent_and_identity($root);
    export_test_concurrent($root);
    stab_check(file_get_contents($root.'/unrelated')==='outside request','unrelated sentinel survives both concurrent exports');
} finally {
    stab_remove_tree($root);
}
