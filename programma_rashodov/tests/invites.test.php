<?php
declare(strict_types=1);
$s=file_get_contents(__DIR__.'/../hosting/index.php');
$prefix=substr($s,0,strpos($s,"\ntry{\n  \$host"));
eval(substr($prefix,5));
$private=sys_get_temp_dir().'/finance-invite-test-'.bin2hex(random_bytes(8));mkdir($private,0700);
$path=$private.'/users.json';
function expect($v){if(!$v)throw new RuntimeException('Assertion failed');}
try{
$a=str_repeat('a',32);$b=str_repeat('b',32);$c=str_repeat('c',32);$d=str_repeat('d',32);
$pw='example-password-only-for-test';
expect(inviteCodes()===[]);
expect(registerInvited($path,'one',$pw,$a)===null);
writej($private.'/invites.json',[$a,$b]);
expect(registrationOpen([],inviteCodes()));
expect(registerInvited($path,'one',$pw,$c)===null);
expect(registerInvited($path,'one',$pw,$a)!==null);
expect(registerInvited($path,'another',$pw,$a)===null);
expect(registerInvited($path,'one',$pw,$b)===null);
expect(registerInvited($path,'two',$pw,$b)!==null);
expect(!registrationOpen(readj($path),inviteCodes()));
writej($private.'/invites.json',[$a,$b,$c]);
expect(registrationOpen(readj($path),inviteCodes()));
expect(registerInvited($path,'three',$pw,$c)!==null);
expect(count(readj($path))===3);
expect(password_verify($pw,readj($path)['three']['hash']));
expect(readj($path)['three']['invite']===hash('sha256',$c));
writej($private.'/invites.json',[$d,$d]);
expect(inviteCodes()===[]);
expect(registerInvited($path,'four',$pw,$d)===null);
writej($private.'/invites.json',[]);
expect(!registrationOpen(readj($path),inviteCodes()));
echo "Invite registration tests passed.\n";
}finally{foreach(glob($private.'/*')?:[] as $f)unlink($f);rmdir($private);}
