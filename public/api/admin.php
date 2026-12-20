<?php
require __DIR__.'/../../backend/bootstrap.php';require __DIR__.'/../../backend/lib/AdminApi.php';
try{session_boot();$u=require_admin();$verb=$_SERVER['REQUEST_METHOD'];$d=[];if($verb==='POST'){csrf($_SERVER['HTTP_X_CSRF_TOKEN']??null);$d=input();rate_limit('admin:'.$u['user_id'],180,60);}session_write_close();$a=$_GET['action']??'catalogue';if(!is_string($a))throw new HttpError(400,'Invalid action.');respond(AdminApi::handle($a,$verb,$d));}
catch(HttpError $e){respond(['error'=>$e->getMessage()],$e->status);}catch(InvalidArgumentException $e){respond(['error'=>$e->getMessage()],422);}catch(Throwable $e){error_log('ABnexus admin: '.$e);respond(['error'=>'Could not save this change. Check the server log and run setup if needed.'],500);}
