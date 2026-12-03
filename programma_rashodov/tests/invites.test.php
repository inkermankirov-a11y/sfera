<?php
declare(strict_types=1);
$s=file_get_contents(__DIR__.'/../hosting/index.php');
$prefix=substr($s,0,strpos($s,"\ntry{\n  \$host"));
eval(substr($prefix,5));
$private=sys_get_temp_dir().'/finance-license-test-'.bin2hex(random_bytes(8));mkdir($private,0700);$path=$private.'/users.json';
function expect($v){if(!$v)throw new RuntimeException('Assertion failed');}
function denies(callable $fn){try{$fn();}catch(RuntimeException $e){return true;}return false;}
try{
expect(FINANCE_SESSION_TTL===30*86400);expect(!sessionExpired(['last'=>100],100+86400));expect(sessionExpired(['last'=>100],101+FINANCE_SESSION_TTL));$cookie=sessionCookieOptions(123);expect($cookie['secure']&&$cookie['httponly']&&$cookie['samesite']==='Lax'&&$cookie['path']==='/finance/');
$code=str_repeat('a',32);$bad=str_repeat('b',32);$pw='example-password-only-for-test';
expect(!registrationOpen([]));expect(registerInvited($path,'owner',$pw,$code)===null);
writej($private.'/admin.json',['login'=>'owner','code'=>$code]);
expect(registrationOpen([]));expect(registerInvited($path,'stranger',$pw,$code)===null);expect(registerInvited($path,'owner',$pw,$bad)===null);
$admin=registerInvited($path,'owner',$pw,$code);expect(isOwner($admin));expect(!registrationOpen(readj($path)));expect(registerInvited($path,'other',$pw,$code)===null);
$first=issueLicense($path,$admin['id'],'Друг');expect($first['number']===1);expect(registrationOpen(readj($path)));
expect(registerInvited($path,'friend',$pw,$bad)===null);$friend=registerInvited($path,'friend',$pw,$first['code']);expect($friend&&!isOwner($friend));expect(accountAllowed($friend));expect(!registrationOpen(readj($path)));expect(registerInvited($path,'again',$pw,$first['code'])===null);expect(licenseStatus(licenseBook()[$first['id']],readj($path))==='active');
expect(denies(function()use($path,$friend){issueLicense($path,$friend['id'],'no');}));expect(denies(function()use($path,$friend,$first){updateLicense($path,$friend['id'],$first['id'],'revoke');}));
updateLicense($path,$admin['id'],$first['id'],'revoke');expect(!accountAllowed($friend));updateLicense($path,$admin['id'],$first['id'],'restore');expect(accountAllowed($friend));
$second=issueLicense($path,$admin['id'],'Ещё');expect($second['number']===2);expect(registerInvited($path,'third',$pw,$second['code'])!==null);expect(count(readj($path))===3);expect(strpos(file_get_contents(licensePath()),$first['code'])===false);
expect(!claimOwner($path,'friend',$friend['id'],$code));expect(password_verify($pw,$admin['hash']));
$oldPath=$private.'/old-users.json';$old=['id'=>bin2hex(random_bytes(16)),'hash'=>password_hash($pw,PASSWORD_DEFAULT)];writej($oldPath,['owner'=>$old]);expect(accountAllowed($old));expect(!claimOwner($oldPath,'owner',$old['id'],$bad));expect(claimOwner($oldPath,'owner',$old['id'],$code));expect(isOwner(readj($oldPath)['owner']));
expect(validuser('my_name'));expect(validuser('user@example.com'));expect(validuser('+79991234567'));expect(validuser('89991234567'));expect(!validuser('bad login'));expect(!validuser('bad@'));expect(!validuser('../x'));expect(normalizeLogin(' User@Example.com ')==='user@example.com');
$third=issueLicense($path,$admin['id'],'Email');expect(registerInvited($path,'user@example.com',$pw,$bad)===null);expect(registerInvited($path,'user@example.com',$pw,$third['code'])!==null);
$fourth=issueLicense($path,$admin['id'],'Телефон');expect(registerInvited($path,'+79991234567',$pw,$fourth['code'])!==null);expect(registerInvited($path,'another@example.com',$pw,$fourth['code'])===null);
expect(!registrationOpen(readj($path)));expect(strpos($prefix,'if($reg||$open)')===false);expect(strpos($prefix,'if($reg&&!$open)')===false);expect(strpos($prefix,'?register=1')!==false);
$fifth=issueLicense($path,$admin['id'],'Recovery');$row=licenseBook()[$fifth['id']];expect(recoverLicenseCode($row)===$fifth['code']);
expect(denies(function()use($path,$friend,$fifth){reissueLicense($path,$friend['id'],$fifth['id']);}));
expect(reissueLicense($path,$admin['id'],$fifth['id']));$row=licenseBook()[$fifth['id']];$new=recoverLicenseCode($row);expect($new!==null&&$new!==$fifth['code']);expect($row['number']===$fifth['number']);expect(registerInvited($path,'reissue_user',$pw,$fifth['code'])===null);expect(registerInvited($path,'reissue_user',$pw,$new)!==null);expect(!reissueLicense($path,$admin['id'],$fifth['id']));
$legacy=issueLicense($path,$admin['id'],'Legacy');$book=licenseBook();unset($book[$legacy['id']]['generation']);writej(licensePath(),$book);expect(recoverLicenseCode(licenseBook()[$legacy['id']])===null);expect(reissueLicense($path,$admin['id'],$legacy['id']));expect(recoverLicenseCode(licenseBook()[$legacy['id']])!==null);expect(licenseBook()[$legacy['id']]['number']===$legacy['number']);
echo "Owner and license tests passed.\n";
}finally{foreach(glob($private.'/*')?:[] as $f)unlink($f);rmdir($private);}
