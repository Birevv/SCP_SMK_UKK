<section id="pkl-guide" data-category="Panduan PKL" class="scroll-mt-24 space-y-8">

    {{-- Breadcrumb & Title --}}
    <div>
        <nav class="flex items-center gap-2 text-xs sm:text-sm text-slate-600 dark:text-zinc-400 mb-2.5" aria-label="Breadcrumb">
            <span>Dokumentasi</span>
            <span class="text-slate-300 dark:text-zinc-600">/</span>
            <span class="text-[#1D4ED8] dark:text-blue-400 font-semibold">Panduan PKL</span>
        </nav>
        <h1 class="text-3xl sm:text-4xl font-extrabold tracking-tight text-slate-900 dark:text-white">
            Panduan Penggunaan Modul PKL
        </h1>
        <p class="mt-3 text-base sm:text-lg text-slate-600 dark:text-slate-300 leading-relaxed">
            Panduan operasional lengkap pengelolaan dan pelaporan <strong class="text-slate-900 dark:text-white">Praktik Kerja Lapangan (PKL)</strong> untuk Siswa PKL, Pembimbing Industri (DUDI), Guru Pembimbing PKL, serta Admin dan Waka Kurikulum pada panel web (<code class="text-[#1D4ED8] dark:text-blue-400 font-mono font-medium">/app</code>) maupun aplikasi <strong class="text-slate-900 dark:text-white">SCP Mobile</strong>.
        </p>
    </div>

    {{-- Sub 1: Ringkasan & Aturan Kunci PKL --}}
    <div class="space-y-4 pt-8 border-t border-slate-200 dark:border-zinc-800">
        <h3 id="pkl-ringkasan" class="scroll-mt-28 text-xl sm:text-2xl font-bold tracking-tight text-slate-900 dark:text-white flex items-center gap-2.5">
            <span class="text-[#1D4ED8] dark:text-blue-400">#</span>
            <span>Ringkasan &amp; Aturan Kunci PKL</span>
        </h3>
        <p class="text-base text-slate-700 dark:text-slate-300 leading-relaxed">
            Seluruh menu PKL berada di bawah grup navigasi <strong class="text-slate-900 dark:text-white">Manajemen PKL</strong> pada panel web. Di dalam panel juga tersedia halaman <strong class="text-slate-900 dark:text-white">Panduan PKL</strong> (<code class="text-[#1D4ED8] dark:text-blue-400 font-mono font-medium">/app/pkl-guide</code>) yang otomatis menyesuaikan tab awal sesuai peran akun yang sedang login.
        </p>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-sm">
            <div class="p-4 rounded-xl border border-slate-200 dark:border-zinc-800 bg-white dark:bg-[#12141c] space-y-1.5">
                <span class="text-xs font-semibold text-slate-600 dark:text-zinc-400 uppercase tracking-wider block">Batas Pengisian Jurnal</span>
                <strong class="text-base text-slate-900 dark:text-white block">Hari-H s/d H+1 (23:59 WIB)</strong>
                <p class="text-slate-600 dark:text-slate-400 leading-relaxed">Jurnal kegiatan siswa wajib diisi pada hari kegiatan atau paling lambat keesokan harinya pukul 23:59 WIB.</p>
            </div>
            <div class="p-4 rounded-xl border border-slate-200 dark:border-zinc-800 bg-white dark:bg-[#12141c] space-y-1.5">
                <span class="text-xs font-semibold text-slate-600 dark:text-zinc-400 uppercase tracking-wider block">Otoritas Validasi</span>
                <strong class="text-base text-slate-900 dark:text-white block">Pembimbing Industri (DUDI)</strong>
                <p class="text-slate-600 dark:text-slate-400 leading-relaxed">Hanya Pembimbing DUDI tempat siswa ditempatkan yang dapat menyetujui atau meminta revisi jurnal harian.</p>
            </div>
            <div class="p-4 rounded-xl border border-slate-200 dark:border-zinc-800 bg-white dark:bg-[#12141c] space-y-1.5">
                <span class="text-xs font-semibold text-slate-600 dark:text-zinc-400 uppercase tracking-wider block">Bukti Foto Kegiatan</span>
                <strong class="text-base text-slate-900 dark:text-white block">Kamera Realtime + GPS</strong>
                <p class="text-slate-600 dark:text-slate-400 leading-relaxed">Untuk status Hadir PKL, foto diambil langsung dari kamera perangkat dengan watermark waktu WIB dan koordinat lokasi.</p>
            </div>
        </div>

        <div class="overflow-x-auto rounded-xl border border-slate-200 dark:border-zinc-800 bg-white dark:bg-[#12141c]">
            <table class="w-full text-left text-sm sm:text-base">
                <thead class="bg-slate-50 dark:bg-zinc-900 text-slate-800 dark:text-slate-200 font-semibold border-b border-slate-200 dark:border-zinc-800">
                    <tr>
                        <th class="py-3 px-4 w-52 sm:w-60">Menu Manajemen PKL</th>
                        <th class="py-3 px-4">Fungsi Utama</th>
                        <th class="py-3 px-4">Peran Utama</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-zinc-800 text-slate-700 dark:text-slate-300">
                    <tr>
                        <td class="py-3 px-4 font-semibold text-slate-900 dark:text-white">Dashboard PKL</td>
                        <td class="py-3 px-4">Pantauan harian status pengisian jurnal per tanggal, kelas, dan DUDI.</td>
                        <td class="py-3 px-4">Admin, Waka, Guru Pembimbing, Pembimbing DUDI</td>
                    </tr>
                    <tr>
                        <td class="py-3 px-4 font-semibold text-slate-900 dark:text-white">Data DUDI / Industri</td>
                        <td class="py-3 px-4">Master data instansi mitra, PIC lapangan, dan pembuatan otomatis akun Pembimbing Industri.</td>
                        <td class="py-3 px-4">Admin &amp; Waka Kurikulum</td>
                    </tr>
                    <tr>
                        <td class="py-3 px-4 font-semibold text-slate-900 dark:text-white">Penempatan PKL</td>
                        <td class="py-3 px-4">Pemetaan siswa kelas XII ke DUDI tujuan beserta Guru Pembimbing sekolah.</td>
                        <td class="py-3 px-4">Admin &amp; Waka Kurikulum</td>
                    </tr>
                    <tr>
                        <td class="py-3 px-4 font-semibold text-slate-900 dark:text-white">Jurnal Siswa PKL</td>
                        <td class="py-3 px-4">Pengisian laporan harian siswa, pemeriksaan foto realtime, serta validasi Setujui / Minta Revisi.</td>
                        <td class="py-3 px-4">Siswa PKL, Pembimbing DUDI, Guru (read-only)</td>
                    </tr>
                    <tr>
                        <td class="py-3 px-4 font-semibold text-slate-900 dark:text-white">Jurnal Guru PKL</td>
                        <td class="py-3 px-4">Pencatatan kunjungan monitoring Guru Pembimbing ke DUDI beserta bukti foto dan cetak laporan.</td>
                        <td class="py-3 px-4">Guru Pembimbing PKL, Admin &amp; Waka</td>
                    </tr>
                    <tr>
                        <td class="py-3 px-4 font-semibold text-slate-900 dark:text-white">Raport PKL</td>
                        <td class="py-3 px-4">Pengisian nilai akhir kompetensi dan sikap kerja PKL per penempatan siswa.</td>
                        <td class="py-3 px-4">Pembimbing DUDI, Guru Pembimbing, Admin &amp; Waka</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    {{-- Sub 2: Panduan Siswa PKL --}}
    <div class="space-y-4 pt-8 border-t border-slate-200 dark:border-zinc-800">
        <h3 id="pkl-siswa" class="scroll-mt-28 text-xl sm:text-2xl font-bold tracking-tight text-slate-900 dark:text-white flex items-center gap-2.5">
            <span class="text-[#1D4ED8] dark:text-blue-400">#</span>
            <span>Panduan untuk Siswa PKL</span>
        </h3>
        <div class="rounded-xl border border-slate-200 dark:border-zinc-800 bg-white dark:bg-[#12141c] divide-y divide-slate-100 dark:divide-zinc-800 text-sm sm:text-base">
            <div class="p-4 sm:p-5">
                <span class="font-bold text-slate-900 dark:text-white block text-base sm:text-lg mb-2">Langkah Pengisian Jurnal Harian</span>
                <ol class="list-decimal list-inside space-y-2.5 text-slate-700 dark:text-slate-300 leading-relaxed">
                    <li>Masuk ke panel web di <strong class="text-slate-900 dark:text-white">Manajemen PKL &gt; Jurnal Siswa PKL</strong> lalu klik <strong class="text-[#1D4ED8] dark:text-blue-400">Buat</strong>, atau buka menu <strong class="text-slate-900 dark:text-white">Jurnal PKL</strong> dari beranda aplikasi <strong class="text-slate-900 dark:text-white">SCP Mobile</strong>.</li>
                    <li>Pilih <strong class="text-slate-900 dark:text-white">Tanggal Kegiatan PKL</strong> (hari ini atau maksimal 1 hari sebelumnya). Nama tempat DUDI otomatis terisi dan terkunci sesuai data penempatan aktif.</li>
                    <li>Pilih status <strong class="text-slate-900 dark:text-white">Hadir PKL</strong>, <strong class="text-slate-900 dark:text-white">Sakit</strong>, atau <strong class="text-slate-900 dark:text-white">Izin</strong>. Bila berstatus <strong class="text-slate-900 dark:text-white">Hadir PKL</strong>, pilih mode kerja sesuai penugasan: <code class="text-[#1D4ED8] dark:text-blue-400 font-mono font-medium">WFO</code>, <code class="text-[#1D4ED8] dark:text-blue-400 font-mono font-medium">WFA</code>, <code class="text-[#1D4ED8] dark:text-blue-400 font-mono font-medium">WFC</code>, atau <code class="text-[#1D4ED8] dark:text-blue-400 font-mono font-medium">WFH</code>.</li>
                    <li>Isi ringkasan pekerjaan pada kolom <strong class="text-slate-900 dark:text-white">Uraian Kegiatan / Pekerjaan PKL</strong>. Untuk status <strong class="text-slate-900 dark:text-white">Hadir PKL</strong>, ambil foto langsung menggunakan kamera perangkat (bukan unggah galeri) dengan izin kamera dan GPS aktif agar watermark waktu WIB dan lokasi tercatat.</li>
                    <li>Tekan <strong class="text-emerald-600 dark:text-emerald-400 font-semibold">Create / Simpan</strong>. Status awal jurnal adalah <span class="text-amber-600 dark:text-amber-400 font-medium">Menunggu</span> hingga diperiksa Pembimbing Industri (DUDI).</li>
                </ol>
            </div>
            <div class="p-4 sm:p-5 bg-slate-50 dark:bg-zinc-900 space-y-1.5">
                <span class="font-bold text-slate-900 dark:text-white block">Ketentuan Edit, Sakit/Izin, dan Kartu Mobile</span>
                <ul class="list-disc list-inside space-y-1.5 text-slate-700 dark:text-slate-300 leading-relaxed">
                    <li>Saat status <strong class="text-slate-900 dark:text-white">Sakit</strong> atau <strong class="text-slate-900 dark:text-white">Izin</strong>, foto kegiatan dan mode kerja tidak diwajibkan, namun keterangan tetap harus diisi.</li>
                    <li>Selama jurnal belum berstatus <strong class="text-slate-900 dark:text-white">Disetujui</strong> dan masih dalam batas H+1 pukul 23:59 WIB, siswa tetap dapat memperbarui isian jika diminta revisi (perubahan tercatat di log edit).</li>
                    <li>Selama periode PKL aktif pada Kalender Akademik, beranda aplikasi <strong class="text-slate-900 dark:text-white">SCP Mobile</strong> menampilkan nama tempat PKL aktif dengan keterangan <strong class="text-slate-900 dark:text-white">KBM di Tempat PKL</strong>.</li>
                </ul>
            </div>
        </div>
    </div>

    {{-- Sub 3: Panduan Pembimbing Industri (DUDI) --}}
    <div class="space-y-4 pt-8 border-t border-slate-200 dark:border-zinc-800">
        <h3 id="pkl-dudi" class="scroll-mt-28 text-xl sm:text-2xl font-bold tracking-tight text-slate-900 dark:text-white flex items-center gap-2.5">
            <span class="text-[#1D4ED8] dark:text-blue-400">#</span>
            <span>Panduan untuk Pembimbing Industri (DUDI)</span>
        </h3>
        <div class="rounded-xl border border-slate-200 dark:border-zinc-800 bg-white dark:bg-[#12141c] p-4 sm:p-5 text-sm sm:text-base space-y-3">
            <ol class="list-decimal list-inside space-y-2.5 text-slate-700 dark:text-slate-300 leading-relaxed">
                <li>Masuk ke panel web (<code class="text-[#1D4ED8] dark:text-blue-400 font-mono font-medium">/app</code>) memakai akun Pembimbing Industri yang diberikan sekolah, lalu segera ganti kata sandi default melalui menu <strong class="text-slate-900 dark:text-white">Profil</strong> di pojok kanan atas.</li>
                <li>Buka <strong class="text-slate-900 dark:text-white">Manajemen PKL &gt; Dashboard PKL</strong> untuk memantau kehadiran dan status pengisian jurnal harian khusus siswa yang ditempatkan di instansi Anda.</li>
                <li>Buka <strong class="text-slate-900 dark:text-white">Manajemen PKL &gt; Jurnal Siswa PKL</strong>, klik <strong class="text-slate-900 dark:text-white">Lihat / Detail</strong> pada jurnal siswa, lalu tekan <strong class="text-[#1D4ED8] dark:text-blue-400">Tampilkan Gambar</strong> untuk mengecek foto realtime beserta watermark waktu WIB dan lokasi GPS.</li>
                <li>Pilih <strong class="text-emerald-600 dark:text-emerald-400 font-semibold">Setujui Jurnal</strong> jika aktivitas sudah sesuai (catatan otomatis terkunci), atau pilih <strong class="text-amber-600 dark:text-amber-400 font-semibold">Minta Revisi</strong> agar siswa dapat memperbaiki laporannya.</li>
                <li>Menjelang atau setelah periode PKL berakhir, buka <strong class="text-slate-900 dark:text-white">Manajemen PKL &gt; Raport PKL</strong> untuk mengisi nilai akhir kompetensi dan sikap kerja siswa sesuai panduan rentang skor pada formulir.</li>
            </ol>
        </div>
    </div>

    {{-- Sub 4: Panduan Guru Pembimbing PKL --}}
    <div class="space-y-4 pt-8 border-t border-slate-200 dark:border-zinc-800">
        <h3 id="pkl-guru" class="scroll-mt-28 text-xl sm:text-2xl font-bold tracking-tight text-slate-900 dark:text-white flex items-center gap-2.5">
            <span class="text-[#1D4ED8] dark:text-blue-400">#</span>
            <span>Panduan untuk Guru Pembimbing PKL</span>
        </h3>
        <div class="rounded-xl border border-slate-200 dark:border-zinc-800 bg-white dark:bg-[#12141c] divide-y divide-slate-100 dark:divide-zinc-800 text-sm sm:text-base">
            <div class="p-4 sm:p-5">
                <ol class="list-decimal list-inside space-y-2.5 text-slate-700 dark:text-slate-300 leading-relaxed">
                    <li>Buka <strong class="text-slate-900 dark:text-white">Manajemen PKL &gt; Dashboard PKL</strong>. Daftar siswa otomatis terfilter hanya untuk siswa dan DUDI bimbingan Anda. Manfaatkan filter tanggal, kelas, DUDI, serta status <strong class="text-slate-900 dark:text-white">Belum Isi Jurnal</strong> untuk menindaklanjuti siswa yang belum melapor.</li>
                    <li>Buka <strong class="text-slate-900 dark:text-white">Manajemen PKL &gt; Jurnal Siswa PKL</strong> untuk meninjau uraian pekerjaan, mode kerja, status validasi DUDI, dan bukti foto (akses Guru pada menu ini bersifat pemantauan / read-only).</li>
                    <li>Saat melaksanakan kunjungan atau monitoring ke instansi mitra, catat hasilnya melalui <strong class="text-slate-900 dark:text-white">Manajemen PKL &gt; Jurnal Guru PKL</strong>: pilih DUDI binaan, tanggal kunjungan, isi catatan pembinaan, dan ambil <strong class="text-slate-900 dark:text-white">Bukti Foto Monitoring PKL</strong> secara realtime. Laporan kunjungan dapat dicetak langsung dari halaman tabel.</li>
                    <li>Koordinasikan kelengkapan penilaian akhir siswa bimbingan pada menu <strong class="text-slate-900 dark:text-white">Manajemen PKL &gt; Raport PKL</strong> bersama Pembimbing Industri.</li>
                </ol>
            </div>
            <div class="p-4 sm:p-5 bg-slate-50 dark:bg-zinc-900">
                <p class="text-slate-700 dark:text-slate-300 leading-relaxed">
                    <strong class="text-slate-900 dark:text-white">Catatan KBM Kelas PKL:</strong> Kelas yang tercakup dalam agenda <strong class="text-slate-900 dark:text-white">Praktik Kerja Lapangan (PKL)</strong> pada Kalender Akademik otomatis ditandai <strong class="text-slate-900 dark:text-white">Sedang PKL</strong>, sehingga guru mata pelajaran tidak perlu mengisi jurnal KBM reguler untuk kelas tersebut selama periode berlangsung.
                </p>
            </div>
        </div>
    </div>

    {{-- Sub 5: Panduan Admin & Waka Kurikulum --}}
    <div class="space-y-4 pt-8 border-t border-slate-200 dark:border-zinc-800">
        <h3 id="pkl-admin" class="scroll-mt-28 text-xl sm:text-2xl font-bold tracking-tight text-slate-900 dark:text-white flex items-center gap-2.5">
            <span class="text-[#1D4ED8] dark:text-blue-400">#</span>
            <span>Panduan untuk Admin &amp; Waka Kurikulum</span>
        </h3>
        <div class="rounded-xl border border-slate-200 dark:border-zinc-800 bg-white dark:bg-[#12141c] divide-y divide-slate-100 dark:divide-zinc-800 text-sm sm:text-base">
            <div class="p-4 sm:p-5">
                <span class="font-bold text-slate-900 dark:text-white block text-base sm:text-lg mb-2">Urutan Setup Periode PKL</span>
                <ol class="list-decimal list-inside space-y-2.5 text-slate-700 dark:text-slate-300 leading-relaxed">
                    <li><strong class="text-slate-900 dark:text-white">Input Data DUDI / Industri:</strong> buka <strong class="text-slate-900 dark:text-white">Manajemen PKL &gt; Data DUDI / Industri</strong>, lengkapi kode DUDI, nama instansi, pembimbing lapangan (PIC), telepon/WA, dan alamat. Aktifkan opsi <strong class="text-[#1D4ED8] dark:text-blue-400">Auto-Generate Akun Pembimbing Industri</strong> agar sistem otomatis membuatkan akun mitra (password default: <code class="text-[#1D4ED8] dark:text-blue-400 font-mono font-medium">password</code>).</li>
                    <li><strong class="text-slate-900 dark:text-white">Atur Penempatan PKL:</strong> buka <strong class="text-slate-900 dark:text-white">Manajemen PKL &gt; Penempatan PKL</strong> untuk memasangkan siswa kelas XII dengan DUDI tujuan dan Guru Pembimbing sekolah. Nama DUDI yang diperbarui di master DUDI akan otomatis tersinkronisasi ke penempatan dan jurnal terkait.</li>
                    <li><strong class="text-slate-900 dark:text-white">Aktifkan Agenda PKL di Kalender Akademik:</strong> buka <strong class="text-slate-900 dark:text-white">Manajemen Akademik &gt; Tahun Ajaran</strong> dan tambahkan agenda berkategori <strong class="text-slate-900 dark:text-white">Praktik Kerja Lapangan (PKL)</strong> untuk tingkat/kelas terkait agar status PKL aktif serentak di web dan mobile.</li>
                    <li><strong class="text-slate-900 dark:text-white">Monitoring dan Rekap Akhir:</strong> pantau tingkat pengisian lintas kelas dan DUDI melalui <strong class="text-slate-900 dark:text-white">Dashboard PKL</strong>, tinjau laporan kunjungan di <strong class="text-slate-900 dark:text-white">Jurnal Guru PKL</strong>, dan pastikan seluruh nilai tersimpan pada <strong class="text-slate-900 dark:text-white">Raport PKL</strong>.</li>
                </ol>
            </div>
        </div>
    </div>

    {{-- Sub 6: Kendala Umum PKL --}}
    <div class="space-y-4 pt-8 border-t border-slate-200 dark:border-zinc-800">
        <h3 id="pkl-kendala" class="scroll-mt-28 text-xl sm:text-2xl font-bold tracking-tight text-slate-900 dark:text-white flex items-center gap-2.5">
            <span class="text-[#1D4ED8] dark:text-blue-400">#</span>
            <span>Kendala Umum &amp; Penanganan Cepat PKL</span>
        </h3>
        <div class="overflow-x-auto rounded-xl border border-slate-200 dark:border-zinc-800 bg-white dark:bg-[#12141c]">
            <table class="w-full text-left text-sm sm:text-base">
                <thead class="bg-slate-50 dark:bg-zinc-900 text-slate-800 dark:text-slate-200 font-semibold border-b border-slate-200 dark:border-zinc-800">
                    <tr>
                        <th class="py-3 px-4 w-52 sm:w-60">Kendala</th>
                        <th class="py-3 px-4">Penyebab</th>
                        <th class="py-3 px-4">Langkah Penanganan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-zinc-800 text-slate-700 dark:text-slate-300">
                    <tr>
                        <td class="py-3 px-4 font-semibold text-slate-900 dark:text-white">Koordinat GPS belum muncul</td>
                        <td class="py-3 px-4">Layanan lokasi perangkat belum aktif atau izin lokasi browser ditolak.</td>
                        <td class="py-3 px-4">Aktifkan GPS di perangkat, izinkan akses lokasi pada browser/aplikasi, lalu tekan tombol <strong class="text-slate-900 dark:text-white">Perbarui GPS</strong> sebelum mengambil foto.</td>
                    </tr>
                    <tr>
                        <td class="py-3 px-4 font-semibold text-slate-900 dark:text-white">Foto tersimpan tidak langsung tampil</td>
                        <td class="py-3 px-4">Foto pada halaman Detail dimuat secara on-demand untuk menghemat kuota.</td>
                        <td class="py-3 px-4">Klik tombol <strong class="text-slate-900 dark:text-white">Tampilkan Gambar</strong> atau <strong class="text-slate-900 dark:text-white">Download &amp; Tampilkan Foto</strong>, dan klik <strong class="text-slate-900 dark:text-white">Sembunyikan</strong> jika ingin menutup pratinjau.</td>
                    </tr>
                    <tr>
                        <td class="py-3 px-4 font-semibold text-slate-900 dark:text-white">Jurnal tidak dapat dibuat atau diedit</td>
                        <td class="py-3 px-4">Melewati batas waktu H+1 pukul 23:59 WIB atau jurnal sudah berstatus Disetujui.</td>
                        <td class="py-3 px-4">Pastikan pengisian dilakukan pada hari kegiatan atau maksimal H+1. Jurnal yang telah disetujui Pembimbing DUDI otomatis terkunci permanen.</td>
                    </tr>
                    <tr>
                        <td class="py-3 px-4 font-semibold text-slate-900 dark:text-white">Nama DUDI belum terisi otomatis</td>
                        <td class="py-3 px-4">Siswa belum memiliki data Penempatan PKL berstatus Aktif.</td>
                        <td class="py-3 px-4">Hubungi Admin atau Waka Kurikulum untuk melengkapi pemetaan siswa di menu <strong class="text-slate-900 dark:text-white">Manajemen PKL &gt; Penempatan PKL</strong>.</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

</section>
