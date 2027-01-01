# Mixes voice, trumpet call and a soft pad. python3 intro-sound.py voice.mp3 call.wav out.wav
import numpy as np,sys,subprocess,wave
sr=48000;rd=lambda f:np.frombuffer(subprocess.run(['ffmpeg','-v','error','-i',f,'-f','f32le','-ac','2','-ar',str(sr),'-'],capture_output=True,check=True).stdout,dtype='<f4').reshape(-1,2).copy()
T=65;N=T*sr;v=rd(sys.argv[1]);c=rd(sys.argv[2]);t=np.arange(N)/sr;voice=np.zeros((N,2))
def put(x,at):
    x=x.copy();f=int(.02*sr);x[:f]*=np.linspace(0,1,f)[:,None];x[-f:]*=np.linspace(1,0,f)[:,None];s=int(at*sr);voice[s:s+len(x)]+=x
put(v[:int(4.1*sr)],.9);put(v[int(4.1*sr):],4.1+4.9)
pad=np.zeros((N,2));ch=[[130.81,196,261.63,329.63],[110,164.81,261.63,329.63],[87.31,174.61,261.63,349.23],[98,196,246.94,293.66]]
D=8.0
for i in range(9):
    s=i*D-1.5;env=np.clip((t-s)/3,0,1)*np.clip((s+D+3-t)/3,0,1);env=env*env*(3-2*env);m=env>0
    for k,f in enumerate(ch[i%4] if i<8 else ch[0]):
        for h,a in((1,1),(2,.28),(3,.1)):
            for side in(0,1):
                d=1+(.0012 if side else -.0012);pad[m,side]+=env[m]*a/(k+2)*np.sin(2*np.pi*f*h*d*t[m]+k+side)*(1+.12*np.sin(2*np.pi*.11*t[m]+k))
pad/=abs(pad).max();level=np.interp(t,[0,2,4.5,5,10,11,59.5,61,63,65],[0,.05,.05,.03,.03,.05,.05,.12,.12,0]);pad*=level[:,None]
call=np.zeros((N,2));s=int(4.9*sr);call[s:s+len(c)]=c*.42
g=.125/np.sqrt((v**2).mean());y=voice*g+pad+call;y=np.tanh(y*1.05)
w=wave.open(sys.argv[3],'wb');w.setnchannels(2);w.setsampwidth(2);w.setframerate(sr);w.writeframes((np.clip(y,-1,1)*32767).astype('<i2').tobytes());w.close()
