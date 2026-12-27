<?php
declare(strict_types=1);

// Load the same shared Finance helpers as the deployed module without running
// the request dispatcher or touching the production storage directory.
$hosted = file_get_contents(__DIR__.'/../../hosting/index.php');
$boundary = strpos($hosted, '/* Sloy CRM:');
if ($boundary === false) throw new RuntimeException('Sloy block not found');
eval(substr($hosted, 5, $boundary - 5));
foreach (['support', 'views', 'farm', 'farm-views', 'workshop', 'workshop-views', 'crm'] as $name) require __DIR__.'/../server/'.$name.'.php';

// Exercise the real CRM request handler in a child PHP process because it
// terminates requests with exit. All fixtures live in a temporary directory.
if (($argv[1]??'')==='--crm-fixture') {
    $request=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    $_GET=$request['get'];
    $_POST=$request['post'];
    $_FILES=[];
    $_SESSION=['csrf'=>str_repeat('c',64)];
    $_SERVER['REQUEST_METHOD']=$request['method'];
    register_shutdown_function(function() {
        fwrite(STDERR,"HTTP ".(http_response_code()?:200)."\n");
    });
    sloyCRM($request['private'],$request['uid'],$request['admin'],$request['users']);
    exit;
}

function expectSloy(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}
function rejectsSloy(callable $fn): bool {
    try { $fn(); } catch (InvalidArgumentException $e) { return true; }
    return false;
}

$uid = str_repeat('a', 32);
$order = str_repeat('b', 32);
expectSloy(sloyId($uid) && !sloyId('../other'), 'ID validation');
expectSloy(sloyUrl($order, $uid) === '/finance/?sloy=1&owner='.$uid.'&order='.$order, 'Order URL');
expectSloy(sloyUrl() === '/finance/?sloy=1', 'Home URL');
expectSloy(sloyEsc('<tag>') === '&lt;tag&gt;' && sloyEsc([]) === '', 'Escaping');
$_POST = ['value'=>' 12.5 ', 'bad'=>'-1', 'array'=>[]];
expectSloy(sloyNumber('value') === '12.5', 'Number parsing');
expectSloy(rejectsSloy(fn() => sloyNumber('bad')), 'Negative number rejected');
expectSloy(rejectsSloy(fn() => sloyText('array')), 'Array rejected');
expectSloy(sloyNumber('missing') === '', 'Optional number');
expectSloy(sloyDefaults()['status'] === 'new', 'Default order status');
$_SESSION = ['csrf'=>str_repeat('c', 64)];
expectSloy(strpos(sloyHidden('save', '2'), 'name="sloy_csrf"') !== false, 'CSRF field');
expectSloy(strpos(sloyHidden('save', '2'), 'name="revision" value="2"') !== false, 'Revision field');
expectSloy(strpos(sloyCalculator(), 'data-personal-form') !== false, 'Personal calculator');
expectSloy(strpos(sloyCalculator(), 'data-joint-form') !== false, 'Joint calculator');
expectSloy(function_exists('sloyCRM'), 'CRM entry point');

$private = sys_get_temp_dir().'/sloy-module-test-'.bin2hex(random_bytes(8));
mkdir($private, 0700);
try {
    $root = sloyRoot($private, $uid, true);
    expectSloy($root === $private.'/user-'.$uid.'/sloy' && is_dir($root), 'Private storage location');
    expectSloy(!file_exists($private.'/user-'.$uid.'/state.json'), 'Finance data untouched');
} finally {
    if (isset($root) && is_dir($root)) rmdir($root);
    if (is_dir($private.'/user-'.$uid)) rmdir($private.'/user-'.$uid);
    rmdir($private);
}
function crmRequest(string $private,array $users,string $owner,string $uid,string $order,?array $post=null,string $view='',array $extra=[]):array {
    $request=['private'=>$private,'users'=>$users,'uid'=>$uid,'admin'=>$uid===$owner,
        'get'=>array_merge(['owner'=>$owner,'order'=>$order,'view'=>$view],$extra),'post'=>$post??[],'method'=>$post===null?'GET':'POST'];
    if($post!==null)$request['post']['sloy_csrf']=str_repeat('c',64);
    $process=proc_open([PHP_BINARY,__FILE__,'--crm-fixture'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if(!is_resource($process))throw new RuntimeException('Cannot start CRM fixture');
    fwrite($pipes[0],json_encode($request,JSON_THROW_ON_ERROR));fclose($pipes[0]);
    $body=stream_get_contents($pipes[1]);fclose($pipes[1]);
    $status=stream_get_contents($pipes[2]);fclose($pipes[2]);
    $exit=proc_close($process);
    expectSloy($exit===0&&preg_match('/\AHTTP (\d+)\s*\z/',$status,$match)===1,'CRM fixture failed: '.$status);
    return [(int)$match[1],$body];
}
function saveAssignment(string $private,array $users,string $owner,string $order,string $path,string $login):void {
    $x=readj($path);
    [$status,$body]=crmRequest($private,$users,$owner,$owner,$order,[
        'sloy_op'=>'save','revision'=>(string)$x['revision'],'customer'=>'Fixture customer',
        'title'=>'Fixture order','status'=>'new','model'=>'unknown','partnerLogin'=>$login
    ]);
    expectSloy($status===303,'Assignment save failed: '.$body);
}
function removeFixtureTree(string $path):void {
    foreach(scandir($path) as $entry) {
        if($entry==='.'||$entry==='..')continue;
        $child=$path.'/'.$entry;
        if(is_dir($child)&&!is_link($child))removeFixtureTree($child);else unlink($child);
    }
    rmdir($path);
}

$owner=str_repeat('a',32);
$partnerA=str_repeat('b',32);
$partnerB=str_repeat('d',32);
$order=str_repeat('e',32);
$users=['owner'=>['id'=>$owner,'role'=>'admin'],'partnera'=>['id'=>$partnerA],'partnerb'=>['id'=>$partnerB]];
$private=sys_get_temp_dir().'/sloy-privacy-test-'.bin2hex(random_bytes(8));
mkdir($private,0700);
try {
    $root=sloyRoot($private,$owner,true);
    $path=$root.'/order-'.$order.'.json';
    $x=array_merge(sloyDefaults(),[
        'id'=>$order,'customer'=>'Fixture customer','title'=>'Fixture order','created'=>gmdate('c'),
        'revision'=>1,'quote'=>'','partnerUid'=>$partnerA,'partnerLogin'=>'partnera',
        'comments'=>[['who'=>'Партнёр','text'=>'LEGACY_SECRET','date'=>'2026-01-01']],
    ]);
    writej($path,$x);
    [$status,$html]=crmRequest($private,$users,$owner,$partnerA,$order);
    expectSloy($status===200&&!str_contains($html,'LEGACY_SECRET'),'Legacy history must be hidden from partner');
    [$status,$html]=crmRequest($private,$users,$owner,$owner,$order,null,'archive');
    expectSloy($status===200&&str_contains($html,'LEGACY_SECRET'),'Owner retains legacy history');
    [$status,$html]=crmRequest($private,$users,$owner,$partnerA,$order,[
        'sloy_op'=>'progress','progress'=>'printing','comment'=>'A_PRIVATE','partner_scope'=>''
    ]);
    expectSloy($status===303,'Legacy partner can create a scoped comment');
    $x=readj($path);$scopeA=sloyPartnerScope($x);
    expectSloy(sloyId($scopeA),'First comment creates assignment scope');
    [$status]=crmRequest($private,$users,$owner,$owner,$order,[
        'sloy_op'=>'comment','comment'=>'OWNER_TO_A','partner_scope'=>$scopeA
    ]);
    expectSloy($status===303,'Owner sends scoped reply');
    [$status,$html]=crmRequest($private,$users,$owner,$partnerA,$order);
    expectSloy($status===200&&str_contains($html,'A_PRIVATE')&&str_contains($html,'OWNER_TO_A')&&!str_contains($html,'LEGACY_SECRET'),'Partner sees only own assignment');
    saveAssignment($private,$users,$owner,$order,$path,'partnera');
    expectSloy(sloyPartnerScope(readj($path))===$scopeA,'Unchanged assignment retains conversation');
    saveAssignment($private,$users,$owner,$order,$path,'partnerb');
    $scopeB=sloyPartnerScope(readj($path));
    expectSloy(sloyId($scopeB)&&$scopeB!==$scopeA,'Reassignment rotates scope');
    [$status,$html]=crmRequest($private,$users,$owner,$partnerB,$order);
    expectSloy($status===200&&!str_contains($html,'A_PRIVATE')&&!str_contains($html,'OWNER_TO_A')&&!str_contains($html,'LEGACY_SECRET'),'New partner starts clean');
    [$status]=crmRequest($private,$users,$owner,$partnerA,$order);
    expectSloy($status===403,'Previous partner cannot open reassigned order');
    [$status,$html]=crmRequest($private,$users,$owner,$owner,$order,[
        'sloy_op'=>'comment','comment'=>'STALE_OWNER_SECRET','partner_scope'=>$scopeA
    ]);
    expectSloy($status===200&&!str_contains($html,'STALE_OWNER_SECRET')&&count(readj($path)['comments'])===3,'Stale owner tab cannot post into new assignment');
    [$status]=crmRequest($private,$users,$owner,$partnerB,$order,[
        'sloy_op'=>'progress','progress'=>'ready','comment'=>'B_PRIVATE','partner_scope'=>$scopeB
    ]);
    expectSloy($status===303,'New partner can comment');
    [$status,$html]=crmRequest($private,$users,$owner,$partnerB,$order);
    expectSloy($status===200&&str_contains($html,'B_PRIVATE')&&!str_contains($html,'A_PRIVATE'),'New conversation visible only in its scope');
    saveAssignment($private,$users,$owner,$order,$path,'');
    expectSloy(sloyPartnerScope(readj($path))==='','Removal clears active scope');
    [$status]=crmRequest($private,$users,$owner,$owner,$order,[
        'sloy_op'=>'comment','comment'=>'OWNER_ONLY','partner_scope'=>''
    ]);
    expectSloy($status===303,'Unassigned owner message saved privately');
    saveAssignment($private,$users,$owner,$order,$path,'partnera');
    $scopeAgain=sloyPartnerScope(readj($path));
    expectSloy(sloyId($scopeAgain)&&$scopeAgain!==$scopeA&&$scopeAgain!==$scopeB,'Returning partner gets new assignment');
    [$status,$html]=crmRequest($private,$users,$owner,$partnerA,$order,[
        'sloy_op'=>'progress','progress'=>'ready','comment'=>'STALE_PARTNER_SECRET','partner_scope'=>$scopeA
    ]);
    expectSloy($status===200&&count(readj($path)['comments'])===5,'Stale returning partner form rejected');
    [$status,$html]=crmRequest($private,$users,$owner,$partnerA,$order);
    expectSloy($status===200&&!str_contains($html,'A_PRIVATE')&&!str_contains($html,'B_PRIVATE')&&!str_contains($html,'OWNER_ONLY'),'Returning partner sees no previous assignment');
    [$status,$html]=crmRequest($private,$users,$owner,$owner,$order,null,'archive');
    foreach(['LEGACY_SECRET','A_PRIVATE','OWNER_TO_A','B_PRIVATE','OWNER_ONLY'] as $message)
        expectSloy($status===200&&str_contains($html,$message),'Owner retains '.$message);
    $old=readj($path);
    $materialPost=['sloy_op'=>'save','revision'=>(string)$old['revision'],'customer'=>'Fixture customer','title'=>'Fixture order','status'=>'printing','model'=>'ready','partnerLogin'=>'partnera','qty'=>'1','quote'=>'5500','materials_mode'=>'rows',
        'material_type'=>['PETG','PLA','PLA'],'material_color'=>['blue','red','green'],'material_grams'=>['30','10','5'],'material_kg'=>['1234','987','1000'],'material_waste'=>['5','2','0']];
    [$status,$html]=crmRequest($private,$users,$owner,$owner,$order,$materialPost);
    expectSloy($status===303,'Structured materials save: '.$html);
    $saved=readj($path);
    expectSloy(count($saved['materials'])===3&&$saved['grams']==='45'&&$saved['quote']==='5500','Material rows and agreed price persisted');
    [$status,$html]=crmRequest($private,$users,$owner,$owner,$order);
    expectSloy($status===200&&str_contains($html,'data-material-list')&&str_contains($html,'value="5500"')&&str_contains($html,'<summary>Материалы и согласования</summary>'),'Compact form renders saved data');
    [$status,$html]=crmRequest($private,$users,$owner,$partnerA,$order);
    expectSloy($status===200&&str_contains($html,'PETG · blue · 30')&&str_contains($html,'PLA · red · 10')&&!str_contains($html,'1234')&&!str_contains($html,'5500'),'Partner sees material assignment not owner costs');
    $materialPost['revision']=(string)$saved['revision'];$materialPost['material_grams'][1]='-1';
    [$status,$html]=crmRequest($private,$users,$owner,$owner,$order,$materialPost);
    expectSloy($status===200&&readj($path)===$saved,'Negative material rejected without changing order');
    $sharePost=$materialPost;$sharePost['revision']=(string)$saved['revision'];$sharePost['material_grams'][1]='10';$sharePost['shareMode']='split';$sharePost['ownerShare']='50';$sharePost['partnerFee']='321';
    [$status,$html]=crmRequest($private,$users,$owner,$owner,$order,$sharePost);
    expectSloy($status===303,'Revenue share save: '.$html);
    $withShare=readj($path);
    expectSloy($withShare['shareMode']==='split'&&$withShare['ownerShare']==='50'&&$withShare['quote']==='5500'&&$withShare['partnerFee']==='321','Revenue split independent of quote and partner assignment fee');
    [$status,$html]=crmRequest($private,$users,$owner,$owner,$order);
    expectSloy($status===200&&str_contains($html,'data-order-share')&&str_contains($html,'name="ownerShare" value="50"'),'Share slider for owner');
    expectSloy(substr_count($html,'type="range"')===1&&!str_contains($html,'data-order-half')&&!str_contains($html,'data-order-share-bar')&&str_contains($html,'type="hidden" name="shareMode"'),'Only one share slider; no duplicate controls');
    expectSloy(str_contains(sloyOrderShareView([]),'name="ownerShare" value="100"'),'Unconfigured order defaults to owner 100 percent');
    [$status,$html]=crmRequest($private,$users,$owner,$partnerA,$order);
    expectSloy($status===200&&!str_contains($html,'data-order-share')&&!str_contains($html,'5500'),'Private revenue split not shown to partner');
    $sharePost['revision']=(string)$withShare['revision'];$sharePost['ownerShare']='101';
    [$status,$html]=crmRequest($private,$users,$owner,$owner,$order,$sharePost);
    expectSloy($status===200&&readj($path)===$withShare,'Invalid share rejected');
    unset($sharePost['ownerShare'],$sharePost['shareMode']);
    [$status,$html]=crmRequest($private,$users,$owner,$owner,$order,$sharePost);
    expectSloy($status===303&&readj($path)['ownerShare']==='50','Old form retains saved share');
    $before=readj($path);$compact=$sharePost;$compact['revision']=(string)$before['revision'];$compact['order_compact']='1';$compact['quote']='5600';unset($compact['partnerLogin'],$compact['partnerFee']);
    [$status,$html]=crmRequest($private,$users,$owner,$owner,$order,$compact);
    $after=readj($path);expectSloy($status===303&&$after['quote']==='5600'&&$after['partnerUid']===$before['partnerUid']&&$after['partnerFee']===$before['partnerFee']&&$after['comments']===$before['comments'],'Compact save does not erase hidden legacy data');
    [$status,$html]=crmRequest($private,$users,$owner,$owner,$order);
    expectSloy($status===200&&str_contains($html,'data-file-drop')&&!str_contains($html,'<summary>Расчёт цены и срока')&&!str_contains($html,'<summary>Партнёр')&&!str_contains($html,'Взаимодействие с партнёром'),'Compact order keeps attachments only below materials');
    [$status,$html]=crmRequest($private,$users,$owner,$owner,$order,['sloy_op'=>'upload','upload_ajax'=>'1','upload_revision'=>(string)$after['revision']]);
    expectSloy($status===400&&isset(json_decode($html,true)['error']),'Upload returns JSON validation error');

    // Pickup, assembly parts and client records use separate fields and owner-only access.
    $extraPost=$compact;$extraPost['revision']=(string)$after['revision'];
    $extraPost+=['pickup_date'=>'2027-01-15','pickup_note'=>'Pickup fixture','model_changes'=>'Global fixture edit','parts_mode'=>'rows',
        'part_name'=>['Case','Antenna'],'part_qty'=>['2','1'],'part_material'=>['PETG blue','PLA black'],
        'part_spec'=>['80 mm','70 mm'],'part_changes'=>['New hole','Align pin']];
    [$status,$html]=crmRequest($private,$users,$owner,$owner,$order,$extraPost);
    expectSloy($status===303,'Parts and pickup save: '.$html);
    $withParts=readj($path);
    expectSloy(count($withParts['parts'])===2&&$withParts['parts'][1]['changes']==='Align pin'&&$withParts['pickup_date']==='2027-01-15'&&$withParts['quote']==='5600','Parts and pickup persisted, price unchanged');
    [$status,$html]=crmRequest($private,$users,$owner,$owner,$order);
    expectSloy($status===200&&str_contains($html,'Align pin')&&str_contains($html,'Pickup fixture')&&str_contains($html,'data-part-list'),'Order renders parts and notes');
    [$status,$html]=crmRequest($private,$users,$owner,$partnerA,$order);
    expectSloy($status===200&&!str_contains($html,'Align pin')&&!str_contains($html,'Pickup fixture'),'Owner notes remain private');
    $bad=$extraPost;$bad['revision']=(string)$withParts['revision'];$bad['part_qty'][0]='0';
    [$status]=crmRequest($private,$users,$owner,$owner,$order,$bad);
    expectSloy($status===200&&readj($path)===$withParts,'Invalid part quantity does not write');
    $bad=$extraPost;$bad['revision']=(string)$withParts['revision'];$bad['pickup_date']='2027-02-31';
    [$status]=crmRequest($private,$users,$owner,$owner,$order,$bad);
    expectSloy($status===200&&readj($path)===$withParts,'Invalid collection date rejected');
    $compact['revision']=(string)$withParts['revision'];
    [$status]=crmRequest($private,$users,$owner,$owner,$order,$compact);
    $withParts=readj($path);
    expectSloy($status===303&&count($withParts['parts'])===2&&$withParts['pickup_note']==='Pickup fixture','Older form retains extras');

    $f1=['id'=>str_repeat('1',32),'name'=>'private.stl','size'=>1048576,'shared'=>false];
    $f2=['id'=>str_repeat('2',32),'name'=>'shared.3mf','size'=>2097152,'shared'=>true];
    expectSloy(str_contains(sloyFileList(['files'=>[$f1,$f2]],$order),'3,00 МБ всего'),'Total file bytes');
    $partnerFiles=sloyFileList(['files'=>[$f1,$f2]],$order,$owner,true);
    expectSloy(str_contains($partnerFiles,'2,00 МБ всего')&&!str_contains($partnerFiles,'private.stl'),'Partner totals only shared files');
    expectSloy(str_contains(sloyFileList([],$order),'0,00 МБ всего'),'Empty file total');

    $cid=sloyClientId($withParts);
    [$status,$html]=crmRequest($private,$users,$owner,$owner,'',null,'clients');
    expectSloy($status===200&&str_contains($html,'Карточка заказчика')&&str_contains($html,$cid),'Client list from existing orders');
    [$status,$html]=crmRequest($private,$users,$owner,$owner,'',null,'clients',['client'=>$cid]);
    expectSloy($status===200&&str_contains($html,'Телефон')&&str_contains($html,'ВКонтакте'),'Client profile fields');
    $clientPost=['sloy_op'=>'client_save','revision'=>'0','name'=>'Fixture renamed','phone'=>'+1 555 0100','vk'=>'vk.com/fixture','telegram'=>'https://t.me/fixture','other'=>'https://example.com'];
    [$status,$html]=crmRequest($private,$users,$owner,$owner,'',$clientPost,'clients',['client'=>$cid]);
    expectSloy($status===303&&readj($path)===$withParts,'Client profile saved without rewriting order');
    $profile=sloyClientProfile($root,$cid);
    expectSloy($profile['vk']==='https://vk.com/fixture'&&$profile['revision']===1,'Link normalized');
    [$status,$html]=crmRequest($private,$users,$owner,$owner,'',null,'clients',['client'=>$cid]);
    expectSloy($status===200&&str_contains($html,'href="https://vk.com/fixture"')&&str_contains($html,'href="tel:+15550100"')&&str_contains($html,'Fixture order'),'Contact buttons and order history');
    [$status,$html]=crmRequest($private,$users,$owner,$owner,$order);
    expectSloy($status===200&&str_contains($html,'value="Fixture renamed"'),'Renamed client displayed in existing order');
    expectSloy(sloyResolveClient($root,[],'Fixture renamed')===$cid,'New order resolves current client name');
    $bad=$clientPost;$bad['revision']='1';$bad['vk']='javascript:alert(1)';
    [$status]=crmRequest($private,$users,$owner,$owner,'',$bad,'clients',['client'=>$cid]);
    expectSloy($status===200&&sloyClientProfile($root,$cid)===$profile,'Unsafe link rejected');
    [$status]=crmRequest($private,$users,$owner,$partnerA,'',null,'clients',['client'=>$cid]);
    expectSloy($status===403,'Client profile private');
    [$status]=crmRequest($private,$users,$owner,$partnerA,'',$clientPost,'clients',['client'=>$cid]);
    expectSloy($status===403&&sloyClientProfile($root,$cid)===$profile,'Partner cannot edit profile');
    $partnerPost=['sloy_op'=>'partner_save','revision'=>'0','partner_id'=>'','name'=>'Private source','role'=>'source','contact'=>'PRIVATE_CONTACT','note'=>''];
    [$status]=crmRequest($private,$users,$owner,$owner,'',$partnerPost,'partners',['partner'=>'new']);
    expectSloy($status===303,'Create private source partner');
    $dir=sloyPartnersRead($root);$source=array_key_first($dir['partners']);
    $partnerPost['revision']='1';$partnerPost['name']='Private executor';$partnerPost['role']='print';
    [$status]=crmRequest($private,$users,$owner,$owner,'',$partnerPost,'partners',['partner'=>'new']);
    expectSloy($status===303,'Create executor');
    $dir=sloyPartnersRead($root);$executor=array_key_last($dir['partners']);
    [$status,$html]=crmRequest($private,$users,$owner,$partnerA,'',null,'partners');
    expectSloy($status===403&&!str_contains($html,'PRIVATE_CONTACT'),'Directory is owner-only');
    [$status]=crmRequest($private,$users,$owner,$partnerA,'',$partnerPost,'partners');
    expectSloy($status===403&&sloyPartnersRead($root)===$dir,'Partner cannot mutate directory');
    $delegated=$compact;$delegated['revision']=(string)readj($path)['revision'];$delegated['quote']='40000';
    $delegated['shareMode']='split';$delegated['ownerShare']='50';
    $delegated+=['delegation_mode'=>'rows','source_partner'=>$source,'delegation_cost'=>'2000','delegation_margin'=>'60',
        'delegate_partner'=>[$executor,$executor],'delegate_task'=>['PRIVATE_TASK','Second part'],'delegate_deadline'=>['2026-12-30',''],
        'delegate_status'=>['assigned','ready'],'delegate_mode'=>['fixed','percent'],'delegate_fee'=>['6000','10'],'delegate_paid'=>['1000','500']];
    [$status,$html]=crmRequest($private,$users,$owner,$owner,$order,$delegated);
    expectSloy($status===303,'Save delegation: '.$html);
    $savedDelegation=readj($path);$totals=sloyDelegationTotals($savedDelegation,2000000);
    expectSloy($totals['own']===2000000&&$totals['planned']===800000&&$totals['paid']===150000&&$totals['due']===650000&&$totals['left']===1000000&&$totals['cash']===850000&&$totals['margin']==50,'Delegated estimate with fixed and percent');
    expectSloy($savedDelegation['partnerUid']===$withParts['partnerUid']&&$savedDelegation['comments']===$withParts['comments'],'Delegation keeps old assignment and messages');
    [$status,$html]=crmRequest($private,$users,$owner,$owner,$order);
    expectSloy($status===200&&str_contains($html,'PRIVATE_TASK')&&str_contains($html,'Private executor'),'Owner sees delegated task');
    [$status,$html]=crmRequest($private,$users,$owner,$partnerA,$order);
    expectSloy($status===200&&!str_contains($html,'PRIVATE_TASK')&&!str_contains($html,'Private executor')&&!str_contains($html,'40000'),'Legacy partner sees no delegate data');
    $bad=$delegated;$bad['revision']=(string)$savedDelegation['revision'];$bad['delegate_fee'][1]='101';
    [$status]=crmRequest($private,$users,$owner,$owner,$order,$bad);
    expectSloy($status===200&&readj($path)===$savedDelegation,'Invalid percentage cannot change saved order');
    $bad=$delegated;$bad['revision']=(string)$savedDelegation['revision'];$bad['delegate_partner'][0]=str_repeat('f',32);
    [$status]=crmRequest($private,$users,$owner,$owner,$order,$bad);
    expectSloy($status===200&&readj($path)===$savedDelegation,'Unknown partner rejected');
    $cancelled=$savedDelegation;$cancelled['delegations'][0]['status']='cancelled';
    expectSloy(sloyDelegationTotals($cancelled)['planned']===300000,'Cancellation preserves paid amount');
    expectSloy(sloyDelegationTotals(['quote'=>'0'])['left']===0,'Zero quote');
    expectSloy(sloyDelegationTotals(['quote'=>''])['left']===null,'Unknown quote is not zero');
    expectSloy(!file_exists($private.'/user-'.$owner.'/state.json'),'Finance data untouched during CRM requests');
} finally { removeFixtureTree($private); }

echo "Sloy partner privacy tests passed.\n";
echo "Sloy server tests passed.\n";
