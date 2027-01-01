# The Herald call: three notes a natural trumpet can play (G4, C5, G5). python3 sound.py out.wav
import numpy as np,sys,wave
sr=48000;rng=np.random.default_rng(7);N=int(sr*5);out=np.zeros(N)
def note(f,t,d,v,r=.25):
    n=int((d+r)*sr);x=np.arange(n)/sr
    a=np.minimum(1,x/.035)*(1-.25*np.minimum(1,np.maximum(0,x-.05)/.15));a*=1+.25*np.minimum(1,np.maximum(0,x-.3)/max(.1,d-.3));a*=np.where(x<d,1,np.maximum(0,1-(x-d)/r)**2)
    vib=1+.0035*np.sin(2*np.pi*5.2*x)*np.clip((x-.45)/.5,0,1);scoop=1-.012*np.exp(-x/.025)
    y=np.zeros(n)
    for c,g in((1,1),(1.0025,.5),(.9978,.5)):
        ph=2*np.pi*np.cumsum(f*c*vib*scoop)/sr
        for h in range(1,22):
            if f*h>15000:break
            form=np.exp(-((f*h-1250)/1500)**2)+.22*np.exp(-f*h/3500)+.25*(h==1)
            y+=g*form*np.clip(a,0,1.3)**(1+h*.16)*np.sin(h*ph+h*c)
    nz=rng.normal(size=n);nz=np.convolve(nz,np.ones(6)/6,'same')*.05*np.exp(-x/.04)
    s=int(t*sr);y=(y*.16+nz)*v;e=min(N,s+n);out[s:e]+=y[:e-s]
for f,t,d,v in((392,1.0,.2,.7),(523.25,1.3,.2,.8),(784,1.6,1.5,1)):note(f,t,d,v)
note(392,1.6,1.5,.45);note(261.63,1.6,1.6,.4)
L=[]
for k in(0,1):
    m=int(sr*2.6);t=np.arange(m)/sr;ir=rng.normal(size=m)*np.exp(-t/.5);ir=np.convolve(ir,np.ones(9)/9,'same');ir/=np.sqrt((ir**2).sum());ir=np.r_[np.zeros(int(sr*(.018+.007*k))),ir]
    M=1<<int(np.ceil(np.log2(N+len(ir))));wet=np.fft.irfft(np.fft.rfft(out,M)*np.fft.rfft(ir,M),M)[:N];L.append(out+.42*wet)
y=np.stack(L,1);y*=np.clip((5-np.arange(N)/sr)/.6,0,1)[:,None];y=y/abs(y).max()*.79
w=wave.open(sys.argv[1],'wb');w.setnchannels(2);w.setsampwidth(2);w.setframerate(sr);w.writeframes((y*32767).astype('<i2').tobytes());w.close()
