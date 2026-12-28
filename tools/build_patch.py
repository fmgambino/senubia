#!/usr/bin/env python3
"""Construye un patch compatible con Configuraciones → Actualizaciones."""
import argparse, hashlib, json, pathlib, zipfile
p=argparse.ArgumentParser();p.add_argument('--root',default=str(pathlib.Path(__file__).resolve().parents[1]));p.add_argument('--version',required=True);p.add_argument('--from-version',action='append',required=True);p.add_argument('--description',required=True);p.add_argument('--output',required=True);p.add_argument('files',nargs='+');a=p.parse_args();root=pathlib.Path(a.root).resolve();files={}
for name in a.files:
    path=pathlib.PurePosixPath(name)
    if path.is_absolute() or '..' in path.parts or '\\' in name or ':' in name: p.error('Ruta inválida: '+name)
    if not (name.startswith(('app/','public/','database/migrations/')) or name in ('index.php','.htaccess','version.json')):p.error('Ruta no actualizable: '+name)
    src=(root/name).resolve()
    if not src.is_relative_to(root) or not src.is_file():p.error('Archivo ausente: '+name)
    files[name]=hashlib.sha256(src.read_bytes()).hexdigest()
manifest=dict(version=a.version,from_versions=a.from_version,description=a.description,modules=['SENUBIA'],files=files)
with zipfile.ZipFile(a.output,'w',zipfile.ZIP_DEFLATED) as z:
    z.writestr('patch.json',json.dumps(manifest,ensure_ascii=False,indent=2))
    for name in files:z.write(root/name,name)
print(a.output)
