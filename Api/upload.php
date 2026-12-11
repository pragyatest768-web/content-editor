<?php
require __DIR__.'/common.php'; method('POST');
$f=$_FILES['file']??null;
if(!is_array($f)||($f['error']??null)!==UPLOAD_ERR_OK||!is_string($f['tmp_name']??null)||!is_uploaded_file($f['tmp_name'])) fail('Invalid upload');
$name=nameOf($f['name']??null); $ext=strtolower(pathinfo($name,PATHINFO_EXTENSION));
$allowed=['jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','gif'=>'image/gif','webp'=>'image/webp','pdf'=>'application/pdf','txt'=>'text/plain','csv'=>'text/plain','docx'=>'application/vnd.openxmlformats-officedocument.wordprocessingml.document','xlsx'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'];
$mime=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
if(!isset($allowed[$ext])) fail('Unsupported file type');
$office=in_array($ext,['docx','xlsx'],true);
if($office ? !in_array($mime,[$allowed[$ext],'application/zip'],true) : ($ext==='csv' ? !in_array($mime,['text/plain','text/csv','application/csv'],true) : $mime!==$allowed[$ext])) fail('Unsupported file type');
$image=str_starts_with($mime,'image/'); $size=filesize($f['tmp_name']);
if(!$size||$size>($image?5:10)*1024*1024) fail('File size limit exceeded',413);
if($image){$d=@getimagesize($f['tmp_name']); if(!$d||$d[0]>8000||$d[1]>8000||$d[0]*$d[1]>25000000) fail('Invalid image dimensions');}
if($office){
 if(!class_exists('ZipArchive')) fail('PHP ZIP extension required',503);
 $zip=new ZipArchive();
 if($zip->open($f['tmp_name'],ZipArchive::CHECKCONS)!==true) fail('Invalid Office document');
 $total=0; $valid=$zip->numFiles<=2000;
 for($i=0;$valid&&$i<$zip->numFiles;$i++){
  $s=$zip->statIndex($i); if(!$s){$valid=false;break;}
  $entry=$s['name']; $total+=$s['size'];
  if($total>50*1024*1024||$s['size']>20*1024*1024||($s['encryption_method']??0)!==0||preg_match('~(^/|^[a-z]:|(?:^|/)\.\.(?:/|$)|\\\\|vbaProject\.bin|(?:^|/)embeddings/)~i',$entry)) $valid=false;
 }
 $part=$ext==='docx'?'word/document.xml':'xl/workbook.xml';
 $valid=$valid&&$zip->locateName('[Content_Types].xml')!==false&&$zip->locateName($part)!==false;
 $zip->close(); if(!$valid) fail('Invalid or unsupported Office archive');
 $mime=$allowed[$ext];
}
transaction(function(&$db)use($f,$name,$mime,$size,$image,$ext){
 $db['uploads']=array_values(array_filter($db['uploads'],fn($t)=>$t>time()-60)); if(count($db['uploads'])>=10) fail('Upload rate exceeded',429);
 if(count($db['records'])>=1000||array_sum(array_column($db['records'],'size'))+$size>100*1024*1024) fail('Storage quota exceeded',413);
 $parent=parentOf($db['records'],$_POST['parent']??null); $id=bin2hex(random_bytes(16)); $category=$image?'images':($ext==='pdf'?'files':'documents'); $date=(new DateTimeImmutable('now',new DateTimeZone('Asia/Kolkata')))->format('Y/m/d'); $dir=datedDirectory($date);
 $stem=trim(preg_replace('/[^a-zA-Z0-9_-]/','_',pathinfo($name,PATHINFO_FILENAME)),'_-');
 if($stem==='') $stem='file';
 if(preg_match('/^(CON|PRN|AUX|NUL|COM[0-9]|LPT[0-9])$/i',$stem)) $stem='_'.$stem;
 $stem=substr($stem,0,150); $stored=$stem.'.'.$ext; $n=1;
 // Exclusive reservation prevents collisions across different users.
 $reserved=false;
 for($n=0;$n<10000;$n++){
  $stored=$stem.($n?'_'.$n:'').'.'.$ext;
  $handle=@fopen($dir.'/'.$stored,'x');
  if($handle!==false){fclose($handle);$reserved=true;break;}
  if(!file_exists($dir.'/'.$stored)&&!is_link($dir.'/'.$stored)) fail('Storage unavailable',500);
 }
 if(!$reserved) fail('Filename limit exceeded',409);
 if(!move_uploaded_file($f['tmp_name'],$dir.'/'.$stored)){@unlink($dir.'/'.$stored);fail('Save failed',500);}
 $r=['id'=>$id,'name'=>$name,'type'=>'file','mime'=>$mime,'size'=>$size,'parent'=>$parent,'trashed'=>false,'category'=>$category,'ext'=>$ext,'stored'=>$stored,'datePath'=>$date,'url'=>urlOf($id)]; $db['records'][$id]=$r; $db['uploads'][]=time(); return ['url'=>$r['url'],'record'=>$r];
});
