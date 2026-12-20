<?php
require __DIR__.'/../backend/bootstrap.php';session_boot();
try{if($_SERVER['REQUEST_METHOD']!=='POST')throw new HttpError(405,'Use the Sign out button.');csrf($_POST['csrf']??null);$_SESSION=[];setcookie(session_name(),'', ['expires'=>time()-3600,'path'=>base_url().'/','httponly'=>true,'samesite'=>'Lax']);session_destroy();header('Location: '.url('login.php'));}
catch(HttpError $e){http_response_code($e->status);echo e($e->getMessage());}
