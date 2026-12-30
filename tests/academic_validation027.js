const fs=require('fs'),vm=require('vm'),assert=require('assert');
const src=fs.readFileSync(__dirname+'/../public_html/assets/academic.js','utf8');
const parser=src.slice(src.indexOf('function gradeValue027'),src.indexOf('const gradeFmt027'));
const parse=vm.runInNewContext(parser+'\ngradeValue027');
let count=0;
for(const v of [null,undefined,'','   ',0,'0,00','0.0']){assert.strictEqual(parse(v),null);count++}
for(const [a,b] of [[1,1],['5,6',5.6],[8.33,8.33],[10,10]]){assert.strictEqual(parse(a),b);count++}
for(const v of [-1,0.25,10.1,'abc','1e1','5,2,1',false,Infinity]){assert.throws(()=>parse(v));count++}
console.log('PASS '+count+' assertions: browser grade parser');
