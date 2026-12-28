#!/usr/bin/env python3
"""Genera el patch de aplicación sin datos privados."""
from pathlib import Path
import argparse,hashlib,json,zipfile
p=argparse.ArgumentParser();p.add_argument('--output-dir',required=True);a=p.parse_args()
root=Path(__file__).resolve().parents[1];out=Path(a.output_dir).resolve();out.mkdir(parents=True,exist_ok=True)
version=json.loads((root/'version.json').read_text())['version'];patch=out/f'SENUBIA_Patch_0.2.2_a_{version}.zip'
allowed={'.php','.js','.css','.json','.webmanifest','.html','.svg','.png','.jpg','.webp','.txt','.sql'}
files={}
for folder in ['app','public','database/migrations']:
 for f in (root/folder).rglob('*'):
  if f.is_file() and (f.suffix in allowed or f.name=='.htaccess'):files[f.relative_to(root).as_posix()]=f
for name in ['index.php','.htaccess','version.json']:files[name]=root/name
manifest={'version':version,'from_versions':['0.2.2'],'description':'Acceso a Roles y Permisos e institución DEMO.','modules':['Instituciones','Roles y Permisos','Gestión institucional'],'files':{n:hashlib.sha256(f.read_bytes()).hexdigest() for n,f in sorted(files.items())}}
with zipfile.ZipFile(patch,'w',zipfile.ZIP_DEFLATED) as z:
 z.writestr('patch.json',json.dumps(manifest,ensure_ascii=False,indent=2))
 for n,f in sorted(files.items()):z.write(f,n)
with zipfile.ZipFile(patch) as z:
 assert z.testzip() is None
 for n,h in manifest['files'].items():assert hashlib.sha256(z.read(n)).hexdigest()==h
print(patch)
