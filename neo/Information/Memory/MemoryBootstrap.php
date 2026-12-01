<?php

declare(strict_types=1);

namespace Neo\Information\Memory;

class MemoryBootstrap
{
    public function run()
    {
        $sharedMemory = FFI::cdef(<<<'ANSI_C'
            typedef struct shmid_ds {
                struct ipc_perm {
                    int key;
                    unsigned int uid;
                    unsigned int gid;
                    unsigned int cuid;
                    unsigned int cgid;
                    unsigned int mode;
                    unsigned short seq;
                } shm_perm;
                
                int shm_segsz;
                long shm_atime;
                long shm_dtime;
                long shm_ctime;
                int shm_cpid;
                int shm_lpid;
                unsigned short shm_nattch;
                unsigned short shm_unused;
                void *shm_unused2;
                void *shm_unused3;
            } shmid_ds;
        
            int shmget(int key, size_t size, int shmflg);
            void *shmat(int shmid, const void *shmaddr, int shmflg);
            int shmctl(int shmid, int cmd, struct shmid_ds *buf);
        ANSI_C);
    }
}