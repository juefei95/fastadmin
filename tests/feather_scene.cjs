const fs=require('fs'),vm=require('vm'),assert=require('node:assert/strict'),{spawnSync}=require('child_process');
const E=require(require('path').resolve(process.argv[2],'game/core/rooms.js'));
let preview;
vm.runInNewContext(fs.readFileSync('public/assets/js/backend/feathercottage/scene.js','utf8'),{define:(deps,init)=>preview=init()});
for(const r of E.descriptors){
 const layout=E.demo(r);
 const php=spawnSync('php',['-n','-r','require "addons/feathercottage/library/Gallery.php"; echo addons\\feathercottage\\library\\Gallery::layout($argv[1],json_decode(stream_get_contents(STDIN),true));',r.id],{input:JSON.stringify(layout),encoding:'utf8'});
 assert.equal(php.status,0,php.stdout+php.stderr);
 const saved=JSON.parse(php.stdout);
 const restored=preview.layout.validateLayout(r.id,saved);
 assert(restored,r.id);
 const scene=preview.layout.projectScene(r.id,restored);
 assert.equal(JSON.stringify(scene),JSON.stringify(E.scene(r.id,E.validate(r.id,layout))));
 for(const src of [scene.base,...scene.layers.map(l=>l.src)])assert(fs.existsSync('public/feathercottage/v1/'+preview.files[src]),src);
 console.log(r.id,scene.layers.length,'layers OK');
}
