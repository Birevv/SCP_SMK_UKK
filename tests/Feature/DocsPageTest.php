<?php

namespace Tests\Feature;

use Tests\TestCase;

class DocsPageTest extends TestCase
{
    /**
     * Test halaman docs dapat diakses secara publik dan memuat seluruh bagian utama.
     */
    public function test_docs_page_is_accessible(): void
    {
        $response = $this->get('/docs');

        $response->assertStatus(200);
        $response->assertSee('School Class Progress');
        $response->assertSee('SCP Docs');
        $response->assertSee('5 Logika Bisnis Utama');
        $response->assertSee('Dokumentasi Operasional');
        $response->assertSee('Panduan Penggunaan Modul PKL');
        $response->assertSee('Evaluasi Proyek');
        $response->assertSee('Matriks Ketercapaian Rubrik UKK');
    }

    /**
     * Test halaman docs dapat diakses dengan parameter section spesifik.
     */
    public function test_docs_page_supports_section_parameters(): void
    {
        $response = $this->get('/docs/operational-sop');

        $response->assertStatus(200);
        $response->assertSee('SOP 1: Tata Kelola Waka Kurikulum');
        $response->assertSee('SOP 2: Pelaksanaan KBM');
    }

    /**
     * Test section Panduan PKL tampil lengkap di halaman docs beserta navigasi anchor.
     */
    public function test_docs_page_includes_pkl_guide_section(): void
    {
        $response = $this->get('/docs/pkl-guide');

        $response->assertStatus(200);
        $response->assertSee('Panduan Penggunaan Modul PKL');
        $response->assertSee('id="pkl-guide"', false);
        $response->assertSee('href="#pkl-guide"', false);
        $response->assertSee('href="#pkl-siswa"', false);
        $response->assertSee('href="#pkl-dudi"', false);
        $response->assertSee('href="#pkl-guru"', false);
        $response->assertSee('href="#pkl-admin"', false);
        $response->assertSee('Panduan untuk Siswa PKL');
        $response->assertSee('Panduan untuk Pembimbing Industri (DUDI)');
        $response->assertSee('Panduan untuk Guru Pembimbing PKL');
        $response->assertSee('Panduan untuk Admin');
        $response->assertSee('Kendala Umum');
    }
}
