<?php
require __DIR__.'/common.php'; method('POST'); $v=input(); transaction(function(&$db)use($v){if(count($db['records'])>=1000) fail('Record quota exceeded',413); $id=bin2hex(random_bytes(16)); $r=['id'=>$id,'name'=>nameOf($v['name']??null),'type'=>'folder','size'=>0,'parent'=>parentOf($db['records'],$v['parent']??null),'trashed'=>false]; $db['records'][$id]=$r; return ['record'=>$r];});
