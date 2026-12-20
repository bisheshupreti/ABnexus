<?php
require_once __DIR__.'/../../backend/bootstrap.php';
require_once __DIR__.'/../../backend/lib/Api.php';
try{
    session_boot();$u=user();if(!$u)throw new HttpError(401,'Please log in.');$uid=(int)$u['user_id'];
    $action=$_GET['action']??'bootstrap';if(!is_string($action))throw new HttpError(400,'Invalid action.');
    $verb=$_SERVER['REQUEST_METHOD'];if(!in_array($verb,['GET','POST'],true))throw new HttpError(405,'Method not allowed.');
    $d=[];if($verb==='POST'){csrf($_SERVER['HTTP_X_CSRF_TOKEN']??null);$d=input();rate_limit('api:'.$uid,180,60);}
    session_write_close();respond(Api::handle($action,$verb,$uid,$u,$d));
}catch(HttpError $e){respond(['error'=>$e->getMessage()],$e->status);}
catch(InvalidArgumentException $e){respond(['error'=>$e->getMessage()],422);}
catch(Throwable $e){error_log('ABnexus API: '.$e);respond(['error'=>'The request could not be completed. Check the server log or run the setup check.'],500);}
