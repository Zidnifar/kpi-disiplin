<style>
.k3-page{
    width:100%;
    padding:0 8px 28px;
    color:#101828;
    font-family:'Segoe UI',Inter,Arial,sans-serif
}
.k3-page *{
    box-sizing:border-box
}
.k3-stats{
    display:grid;
    grid-template-columns:repeat(4,minmax(0,1fr));
    gap:16px;margin-bottom:20px
}
.k3-card{
    background:#fff;
    border:1px solid #d0d5dd;
    border-radius:18px;
    min-width:0
}
.k3-stat{
    min-height:96px;
    padding:16px 20px;
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:12px
}
.k3-stat-num{
    font-size:clamp(26px,2vw,34px);
    font-weight:700;
    line-height:1.1;
    margin-bottom:6px;
    color:#000
}
.k3-stat-label{
    font-size:13px;
    color:#475467;
}
.k3-stat-ikon{
    width:46px;
    height:46px;
    flex-shrink:0;
    border-radius:13px;
    background:#eef4ff;
    color:#1d4ed8;
    display:flex;
    align-items:center;
    justify-content:center
}
.k3-card-head{
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:12px;
    flex-wrap:wrap;
    padding:20px 22px 12px
}
.k3-card-head h2{
    font-size:19px;
    font-weight:600;
    margin:0;
    color:#101828
}
.k3-card-body{
    padding:0 22px 22px
}
.k3-grid-2{
    display:grid;
    grid-template-columns:minmax(0,1.8fr) minmax(300px,1fr);
    gap:20px;
    margin-bottom:20px;
    align-items:start
}
.k3-grid-form{
    display:grid;
    grid-template-columns:minmax(0,1.6fr) minmax(280px,1fr);
    gap:20px;
    align-items:start
}

.k3-btn{
    display:inline-flex;
    align-items:center;
    justify-content:center;
    gap:8px;
    height:42px;
    padding:0 20px;
    border-radius:11px;
    font-size:14px;
    font-weight:600;
    text-decoration:none;
    cursor:pointer;
    border:1px solid transparent;
    white-space:nowrap;
    font-family:inherit;
    transition:background .2s,border-color .2s
}
.k3-btn-utama{
    background:#ff941c;
    color:#fff
}
.k3-btn-utama:hover{
    background:#e58316
}
.k3-btn-garis{
    background:#fff;
    color:#344054;
    border-color:#d0d5dd
}
.k3-btn-garis:hover{
    background:#f8fafc;
    border-color:#98a2b3
}
.k3-btn-bahaya{
    background:#fff;
    color:#c62828;
    border-color:#f3c7c7
}
.k3-btn-bahaya:hover{
    background:#fdf0f0
}
.k3-btn-kecil{
    height:34px;
    padding:0 13px;
    font-size:13px;
    border-radius:9px
}

.k3-filter{
    display:flex;
    gap:10px;
    flex-wrap:wrap;
    align-items:center;
    padding:0 22px 16px
}
.k3-input,.k3-select,.k3-textarea{
    height:42px;
    border:1px solid #d0dbea;
    border-radius:11px;
    padding:0 14px;
    background:#fff;
    color:#101828;
    font-size:14px;
    font-family:inherit;
    outline:none;
    max-width:100%
}
.k3-select{
    padding-right:36px;
    -webkit-appearance:none;
    appearance:none;
    background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%23101828' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E");
    background-repeat:no-repeat;
    background-position:right 12px center;
    cursor:pointer
}
.k3-textarea{
    height:auto;
    min-height:110px;
    padding:12px 14px;
    resize:vertical;
    width:100%;
    line-height:1.5
}
.k3-input:focus,.k3-select:focus,.k3-textarea:focus{
    border-color:#ff941c;
    box-shadow:0 0 0 3px rgba(255,148,28,.15)
}

.k3-table-wrap{
    width:calc(100% - 44px);
    margin:0 22px 18px;
    overflow-x:auto;
    border:1px solid #d0d5dd;
    border-radius:14px
}
.k3-table{
    width:100%;
    border-collapse:collapse;
    min-width:640px
}
.k3-table th{
    height:46px;
    padding:0 16px;
    background:#f8f9fa;
    color:#344054;
    font-size:13px;
    font-weight:600;
    text-align:left;
    border-bottom:1px solid #d0d5dd;
    white-space:nowrap
}
.k3-table td{
    padding:12px 16px;
    border-bottom:1px solid #eef2f6;
    font-size:14px;
    color:#101828;
    vertical-align:middle
}
.k3-table tr:last-child td{border-bottom:0}
.k3-table .tengah{text-align:center}
.k3-table .kanan{text-align:right}
.k3-table td.k3-kosong{
    text-align:center;
    height:90px;
    color:#667085
}
.k3-sub{
    display:block;
    font-size:12px;
    color:#667085;
    margin-top:2px
}
.k3-ket{
    max-width:260px;
    overflow:hidden;
    text-overflow:ellipsis;
    white-space:nowrap
}
.k3-poin{
    font-weight:700;
    color:#c62828;
    white-space:nowrap
}
.k3-aksi{
    display:flex;
    gap:8px;
    justify-content:flex-end
}
.k3-pagin{padding:0 22px 20px}

.k3-pill{
    display:inline-flex;
    align-items:center;
    gap:6px;
    padding:3px 10px;
    border-radius:12px;
    font-size:12px;
    font-weight:600;
    white-space:nowrap
}
.k3-sev-1{
    background:#fff7e0;
    color:#8a5a00
}
.k3-sev-2{
    background:#ffe9d2;
    color:#9a4a00
}
.k3-sev-3{
    background:#ffdcd2;
    color:#b42318
}
.k3-sev-4{
    background:#fbd5d5;
    color:#8e1111
}
.k3-pill-abu{
    background:#eef2f6;
    color:#475467
}
.k3-pill-hijau{
    background:#e3f6ea;
    color:#1e7a46
}

.k3-bar{
    display:grid;
    grid-template-columns:minmax(70px,100px) minmax(40px,1fr) 44px;
    align-items:center;
    gap:10px;
    margin-bottom:16px;
    font-size:13px
}
.k3-bar:last-child{
    margin-bottom:0
}
.k3-bar-jalur{
    height:11px;
    background:#eef2f6;
    border-radius:6px;
    overflow:hidden
}
.k3-bar-isi{
    height:100%;
    border-radius:6px;
    background:#ff941c
}
.k3-bar-isi.k3-sev-3,.k3-bar-isi.k3-sev-4{background:#c62828}
.k3-bar-isi.k3-sev-2{background:#f0701a}
.k3-bar-isi.k3-sev-1{background:#f5b82e}
.k3-bar-n{
    text-align:right;
    font-weight:600
}

.k3-pintas{
    display:grid;
    grid-template-columns:repeat(3,minmax(0,1fr));
    gap:16px
}
.k3-pintas a{
    display:flex;
    align-items:center;
    gap:14px;
    padding:15px 18px;
    min-height:86px;
    background:#fff;
    border:1px solid #d0d5dd;
    border-radius:18px;
    color:#101828;
    text-decoration:none;
    transition:background .2s,border-color .2s
}
.k3-pintas a:hover{
    background:#fafafa;
    border-color:#ff941c
}
.k3-pintas strong{
    display:block;
    font-size:15px;
    margin-bottom:4px
}
.k3-pintas small{
    font-size:12px;
    color:#667085
}

.k3-field{margin-bottom:20px}
.k3-field label{
    display:block;
    font-size:13px;
    font-weight:600;
    color:#344054;
    margin-bottom:8px
}
.k3-field 
.k3-input,
.k3-field 
.k3-select{width:100%}
.k3-bantuan{
    display:block;
    font-size:12px;
    color:#667085;
    margin-top:5px
}
.k3-error{
    display:block;
    font-size:12px;
    color:#d92d20;
    margin-top:5px
}
.k3-info-list{
    list-style:none;
    margin:0;
    padding:0
}
.k3-info-list li{
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:10px;
    padding:10px 0;
    border-bottom:1px solid #eef2f6;
    font-size:13px
}
.k3-info-list li:last-child{border-bottom:0}
.k3-preview{
    margin-top:14px;
    padding:12px 14px;
    border-radius:12px;
    background:#fff3e6;
    color:#8a4b00;
    font-size:13px;
    display:none
}
.k3-preview strong{font-size:15px}

@media(max-width:1100px){.k3-stats{grid-template-columns:repeat(2,minmax(0,1fr))}.k3-grid-2,.k3-grid-form{grid-template-columns:minmax(0,1fr)}}
@media(max-width:700px){.k3-stats,.k3-pintas{grid-template-columns:1fr}}
</style>
