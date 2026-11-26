import socket,sys
s=socket.socket();s.setsockopt(socket.SOL_SOCKET,socket.SO_REUSEADDR,1);s.bind(('127.0.0.1',2525));s.listen(1)
c,_=s.accept();f=c.makefile('rb');w=lambda t:c.sendall((t+'\r\n').encode())
w('220 prueba');log=[]
datos=False
while True:
    l=f.readline().decode().rstrip('\r\n')
    if not l and not datos: break
    log.append(l)
    if datos:
        if l=='.': datos=False; w('250 OK')
        continue
    u=l.upper()
    if u.startswith('EHLO'): c.sendall(b'250-prueba\r\n250 AUTH LOGIN\r\n')
    elif u.startswith('AUTH'): w('334 VXNlcm5hbWU6')
    elif u.startswith('MAIL') or u.startswith('RCPT'): w('250 OK')
    elif u=='DATA': w('354 adelante'); datos=True
    elif u=='QUIT': w('221 adios'); break
    elif len(log)>=1 and log[-2:-1] and log[-2].upper().startswith('AUTH'): w('334 UGFzc3dvcmQ6')
    else: w('235 OK')
open('smtp_log.txt','w').write('\n'.join(log))
