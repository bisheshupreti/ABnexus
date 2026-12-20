// Browser-side preview and graph for the optional direct-method example.
export function solve(input){
 const defaults={a:2,b:1,c:5,d:1,e:-1,f:1},q={method:'linear_2x2'};
 for(const [key,fallback] of Object.entries(defaults)){
  const raw=input[key]??fallback,n=Number(raw);
  if(typeof raw==='boolean'||typeof raw==='object'||String(raw).trim()===''||!Number.isFinite(n)||Math.abs(n)>1e8)throw Error(`Enter a finite coefficient within ±100000000 for ${key}.`);
  q[key]=n;
 }
 const {a,b,c,d,e,f}=q,det=a*e-b*d,scale=Math.max(Math.abs(a*e),Math.abs(b*d),1e-300);
 if(Math.abs(det)<=1e-12*scale)return {status:'failed',data:{},input:q};
 const dx=c*e-b*f,dy=a*f-c*d,x=dx/det,y=dy/det,residual=Math.max(Math.abs(a*x+b*y-c),Math.abs(d*x+e*y-f));
 if(![x,y,residual].every(Number.isFinite))return {status:'failed',data:{},input:q};
 return {status:'converged',input:q,residual,data:{x,y,det,dx,dy}};
}
export function graph(result,key){
 if(key!=='linear-system'||result.status!=='converged')return null;
 const q=result.input,{x,y}=result.data,span=Math.max(2,Math.abs(x)*.15,Math.abs(y)*.15);
 function line(a,b,c,name,color){
  if(b!==0){const xx=[x-span,x+span];return {x:xx,y:xx.map(v=>(c-a*v)/b),mode:'lines',name,line:{color,width:2}};}
  return {x:[c/a,c/a],y:[y-span,y+span],mode:'lines',name,line:{color,width:2}};
 }
 return {data:[line(q.a,q.b,q.c,'First equation','#087e76'),line(q.d,q.e,q.f,'Second equation','#172f50'),{x:[x],y:[y],mode:'markers',name:'Solution',marker:{color:'#d87a39',size:11}}],layout:{xaxis:{title:'x',range:[x-span,x+span]},yaxis:{title:'y',range:[y-span,y+span]}}};
}
