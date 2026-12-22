define(['jquery','bootstrap','backend','table'], function ($, unused, Backend, Table) {
    const rooms = {ramen:'深夜拉面屋',tea:'得闲饮茶',retro:'穿越80年代',bathroom:'泡泡浴室'};
    function preview(row) {
        require(['backend/feathercottage/scene'], async function (scene) {
            try {
                const state = scene.layout.validateLayout(row.room,JSON.parse(row.layout));
                if (!state) throw Error();
                const d = scene.layout.projectScene(row.room,state);
                const canvas = document.createElement('canvas');
                canvas.width=d.w;
                canvas.height=d.h;
                canvas.style.cssText='display:block;max-width:100%;max-height:75vh;margin:auto';
                const ctx=canvas.getContext('2d');
                const layers=[{src:d.base,x:0,y:0,w:d.w,h:d.h},...d.layers];
                const images=await Promise.all(layers.map(layer=>new Promise((resolve,reject)=>{
                    const im=new Image();
                    im.onload=()=>resolve(im);
                    im.onerror=reject;
                    im.src='/feathercottage/v1/'+scene.files[layer.src];
                })));
                layers.forEach((l,i)=>{
                    ctx.save();
                    if(l.shadow){ctx.shadowColor='#59406852';ctx.shadowBlur=2;ctx.shadowOffsetY=1;}
                    ctx.translate(l.x+l.w/2,l.y+l.h/2);
                    if(l.skew)ctx.transform(1,Math.tan(l.skew*Math.PI/180),0,1,0,0);
                    if(l.flip)ctx.scale(-1,1);
                    ctx.drawImage(images[i],-l.w/2,-l.h/2,l.w,l.h);
                    ctx.restore();
                });
                Layer.open({type:1,title:'作品预览 #'+Number(row.id),area:'75%',content:$('<div>').append(canvas).appendTo('body'),end:()=>$(canvas).parent().remove()});
            } catch(e) { Toastr.error('无法读取作品布局或图片'); }
        });
    }
    return function (kind) {
        const base='feathercottage/'+kind+'/', table=$('#table'), work=kind==='work', like=kind==='like';
        const params=new URLSearchParams(location.search);
        let userId=Number(params.get('user_id'))||0, workId=Number(params.get('work_id'))||0;
        Table.api.init({extend:{index_url:base+'index'}});
        Object.keys(rooms).forEach(key=>$('#room').append(new Option(rooms[key],key)));
        if(like) $('#status').hide();
        if(work) $('#status option[value=hidden]').text('已下架');
        const columns=[{field:'id',title:'ID',sortable:true},{field:'user_id',title:'会员 ID'},
            {field:like?'member':'nickname',title:like?'点赞玩家':work?'作者':'评论玩家',escape:true}];
        if(!work) columns.push({field:'work_id',title:'作品 ID'},{field:'author',title:'作品作者',escape:true});
        columns.push({field:'title',title:'作品名称',escape:true},{field:'room',title:'关卡',formatter:v=>rooms[v]});
        if(work) columns.push({field:'likes',title:'获赞',sortable:true},{field:'comments',title:'评论'});
        if(kind==='comment') columns.push({field:'content',title:'评论内容',escape:true});
        if(!like) columns.push({field:'status',title:'状态',formatter:v=>v==='normal'?'正常':work?'已下架':'已隐藏'});
        columns.push({field:'createtime',title:like?'点赞时间':'发布时间',formatter:Table.api.formatter.datetime});
        columns.push({title:'操作',formatter:function(v,row){
            let html=work?'<button class="btn btn-xs btn-primary preview">预览</button> <button class="btn btn-xs btn-info related">评论</button>':'<button class="btn btn-xs btn-info related">查看作品</button>';
            if(!like && table.data('manage')) html+=' <button class="btn btn-xs btn-warning moderate">'+(row.status==='normal'?(work?'下架':'隐藏'):'恢复')+'</button>';
            return html;
        },events:{
            'click .preview':(e,v,row)=>preview(row),
            'click .related':(e,v,row)=>Fast.api.open('feathercottage/'+(work?'comment':'work')+'/index?work_id='+(work?row.id:row.work_id),work?'作品评论':'查看作品'),
            'click .moderate':function(e,v,row){
                Layer.confirm('确认'+$(e.currentTarget).text()+'该记录？',function(index){
                    Layer.close(index);
                    Fast.api.ajax({url:base+'moderate',data:{id:row.id,status:row.status==='normal'?'hidden':'normal'}},function(){
                        table.bootstrapTable('refresh');
                    });
                });
            }
        }});
        table.bootstrapTable({url:base+'index',columns:[columns],commonSearch:false,showExport:false,
            sortName:'id',sortOrder:'desc',queryParams:function(p){
                return $.extend(p,{room:$('#room').val(),status:$('#status').val(),start:$('#start').val(),end:$('#end').val(),user_id:userId,work_id:workId});
            }});
        Table.api.bindevent(table);
        function refresh(){table.bootstrapTable('refresh',{pageNumber:1});}
        $('#room,#status,#start,#end').on('change',refresh);
        $('#reset-filter').on('click',function(){userId=workId=0;$('#room,#status,#start,#end').val('');table.bootstrapTable('resetSearch','');refresh();});
    };
});
