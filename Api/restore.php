<?php
require __DIR__.'/common.php'; method('POST'); $v=input(); transaction(function(&$db)use($v){$r=recordOf($db['records'],$v['id']??null); $p=$r['parent']; if($p!==null&&(!isset($db['records'][$p])||$db['records'][$p]['trashed'])) $r['parent']=null; $r['trashed']=false; $db['records'][$r['id']]=$r; return ['record'=>$r];});
