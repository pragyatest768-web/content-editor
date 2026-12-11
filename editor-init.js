// Remove the legacy persistent editor draft only.
try {
    localStorage.removeItem("my-doc");
} catch {
    console.warn("Unable to clear previous editor drafts.");
}

async function editorRequest(endpoint, body, csrf) {
    const options = {credentials:'same-origin',cache:'no-store',redirect:'error',signal:AbortSignal.timeout(30000)};
    if (body !== undefined) {
        options.method='POST';
        options.headers={'X-CSRF-Token':csrf};
        if (body instanceof FormData) options.body=body;
        else {options.headers['Content-Type']='application/json';options.body=JSON.stringify(body);}
    }
    const response=await fetch('./api/'+endpoint+'.php',options);
    let data;
    try {data=await response.json();} catch {throw Error('Invalid API response (HTTP '+response.status+')');}
    if(!response.ok||data.success!==true)throw Error(typeof data.message==='string'?data.message:'API request failed (HTTP '+response.status+')');
    return data;
}
function editorAssetURL(value){
    if(typeof value!=='string'||!value.trim())throw Error('Invalid file URL');
    const u=new URL(value,location.href);
    if(u.origin!==location.origin||u.username||u.password||!(u.protocol==='https:'||(u.protocol==='http:'&&['localhost','127.0.0.1','[::1]'].includes(location.hostname))))throw Error('Invalid file URL');
    return u.href;
}
new PremiumEditor("#editor", {
    height: 480,
    theme: "auto",
    statusbar: true,
    compactToolbar: true,
    menubar: "file edit view insert format tools table comments help",
    autosaveKey: null,
    maxImageMB: 8,
    toolbar:
        "undo redo | block | bold italic underline | color bg highlight | align bullets numbers multiList | link image file table | source preview fullscreen || font size strike sub sup painter clear caseBtn | checklist outdent indent lineHeight ltr rtl || history importDoc exportWord exportPdf | media formula template toc special emoji hr pagebreak bookmark codeblock footnote stamp | blocks theme find spell a11y comment comments",

    
    onChange: null,
    aiHandler: async (text, action) => text,
    assetListHandler: async () => {
        const data=await editorRequest('list');
        if(!Array.isArray(data.records)||data.records.length>1000)throw Error('Invalid asset list');
        return data.records.map((r,i)=>{
            if(!r||!/^[a-f0-9]{32}$/.test(r.id)||typeof r.name!=='string'||r.name.length>180||!['file','folder'].includes(r.type))throw Error('Invalid asset record');
            return {id:r.id,name:r.name,kind:r.type,folder:r.parent||'',trashed:r.trashed===true,image:r.type==='file'&&/^image\//.test(r.mime),size:Number(r.size)||0,url:r.type==='file'?editorAssetURL(r.url):'',created:i};
        });
    },
    assetActionHandler: async (action,data) => {
        if(!['create-folder','rename','move','delete','restore'].includes(action))throw Error('Unsupported operation');
        const session=await editorRequest('list');
        if(!session.csrf)throw Error('Authentication required');
        return editorRequest(action,data,session.csrf);
    },
    uploadHandler: async (file,parent=null) => {
        const session=await editorRequest('list');
        if(!session.csrf)throw Error('Authentication required');
        const form=new FormData();form.append('file',file);
        if(parent)form.append('parent',parent);
        const result=await editorRequest('upload',form,session.csrf);
        return editorAssetURL(result.url);
    }
});
