<?php
require __DIR__.'/common.php'; method('POST'); $v=input(); transaction(function(&$db)use($v){$r=recordOf($db['records'],$v['id']??null); if($r['trashed']) fail('Record in trash'); $r['name']=nameOf($v['name']??null); $db['records'][$r['id']]=$r; return ['record'=>$r];});
