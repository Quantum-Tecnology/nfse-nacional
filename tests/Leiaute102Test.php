<?php

declare(strict_types = 1);

namespace QuantumTecnology\NfseNacional\Tests;

use DOMDocument;
use DOMXPath;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use QuantumTecnology\NfseNacional\Danfse;
use QuantumTecnology\NfseNacional\Dps;
use QuantumTecnology\NfseNacional\SchemaValidationException;
use QuantumTecnology\NfseNacional\SchemaValidator;
use stdClass;

/**
 * Leiaute 1.02 da DPS (NT SE/CGNFS-e nº 009).
 *
 * O payload é o mesmo do 1.01: quem integra só informa `version`. Os XSDs são
 * os oficiais de 08/12/2026 (storage/schemes/1.02).
 */
final class Leiaute102Test extends TestCase
{
    private const NS = 'http://www.sped.fazenda.gov.br/nfse';

    #[Test]
    #[DataProvider('versoes')]
    public function oMesmoPayloadValidaNoXsdDaVersaoPedida(?string $pedida, string $esperada): void
    {
        $xml = $this->xml($this->std($pedida));

        $this->assertStringContainsString(' versao="' . $esperada . '">', $xml);
        $this->assertFileExists(SchemaValidator::schemaPath('DPS', $esperada));
        $this->assertSame([], SchemaValidator::errors($xml, 'DPS', $esperada));
    }

    /** @return array<string, array{?string, string}> */
    public static function versoes(): array
    {
        return [
            'sem versão continua no 1.01' => [null, '1.01'],
            '1.01 explícito'              => ['1.01', '1.01'],
            '1.02'                        => ['1.02', '1.02'],
        ];
    }

    #[Test]
    public function seguemNaOrdemDoLeiauteNovo(): void
    {
        $xpath = $this->xpath($this->std());

        $this->assertSame(
            ['tpAmb', 'dhEmi', 'verAplic', 'serie', 'nDPS', 'dCompet', 'tpEmit', 'finNFSe', 'cLocEmi', 'prest', 'toma', 'indDest', 'serv', 'valores', 'IBSCBS'],
            $this->filhos($xpath, '//n:infDPS')
        );
        $this->assertSame(['cTribNac', 'cNBS', 'xDescServ'], $this->filhos($xpath, '//n:cServ'));
        $this->assertSame(['indFinal', 'cIndOp', 'valores'], $this->filhos($xpath, '//n:IBSCBS'));
        $this->assertSame(['CST', 'cClassTrib'], $this->filhos($xpath, '//n:IBSCBS/n:valores/n:trib'));
    }

    #[Test]
    public function semIbscbsAindaSaemFinnfseEInddest(): void
    {
        $std = $this->std();
        unset($std->infDPS->IBSCBS);

        // O aviso de grupo obrigatório não interessa aqui: competência anterior.
        $std->infDPS->dCompet = '2026-07-22';

        $xpath = $this->xpath($std);

        $this->assertSame('0', $xpath->evaluate('string(//n:infDPS/n:finNFSe)'));
        $this->assertSame('0', $xpath->evaluate('string(//n:infDPS/n:indDest)'));
        $this->assertSame([], SchemaValidator::errors($this->xml($std), 'DPS', '1.02'));
    }

    #[Test]
    public function destinatarioSobeParaARaizEValida(): void
    {
        $std                          = $this->std();
        $std->infDPS->IBSCBS->indDest = '1';
        $std->infDPS->IBSCBS->dest    = $this->dest();

        $xpath = $this->xpath($std);

        $this->assertSame('1', $xpath->evaluate('string(//n:infDPS/n:indDest)'));
        $this->assertSame('DESTINATARIO', $xpath->evaluate('string(//n:infDPS/n:dest/n:xNome)'));
        $this->assertSame(0, $xpath->query('//n:IBSCBS/n:dest')->length);
        $this->assertSame([], SchemaValidator::errors($this->xml($std), 'DPS', '1.02'));
    }

    #[Test]
    public function destinatarioInformadoDiretoNaRaizTambemVale(): void
    {
        $std = $this->std();
        unset($std->infDPS->IBSCBS->indDest);
        $std->infDPS->dest = $this->dest();

        $xpath = $this->xpath($std);

        $this->assertSame('1', $xpath->evaluate('string(//n:infDPS/n:indDest)'));
        $this->assertSame([], SchemaValidator::errors($this->xml($std), 'DPS', '1.02'));
    }

    #[Test]
    public function validaComOsGruposOpcionais(): void
    {
        $std = $this->std();

        $std->infDPS->serv->cServ->cTribMun    = '001';
        $std->infDPS->serv->cServ->cIntContrib = 'ABC1';
        $std->infDPS->serv->comExt             = (object) [
            'mdPrestacao' => '4', 'vincPrest' => '0', 'tpMoeda' => '840', 'vServMoeda' => '100.00',
            'nFatura'     => '123', 'vFatura' => '100.00', 'mecAFComexP' => '01', 'mecAFComexT' => '01',
            'movTempBens' => '1', 'nDUIMP' => str_repeat('1', 15), 'nDUE' => str_repeat('2', 14), 'mdic' => '0',
        ];
        $std->infDPS->serv->atvEvento = (object) [
            'xNome' => 'EVENTO', 'dtIni' => '2026-12-01', 'dtFim' => '2026-12-02', 'cMun' => '3170206',
            'end'   => (object) ['CEP' => '38400000', 'xLgr' => 'RUA', 'nro' => '1', 'xBairro' => 'BAIRRO'],
        ];
        $std->infDPS->IBSCBS->valores->trib->gIBSCBS->gTribRegular = (object) ['CSTReg' => '000', 'cClassTribReg' => '000001'];
        $std->infDPS->IBSCBS->valores->trib->gIBSCBS->gDif         = (object) ['pDifUF' => '1.00', 'pDifMun' => '1.00', 'pDifCBS' => '1.00'];

        $xpath = $this->xpath($std);

        $this->assertSame(['CST', 'cClassTrib', 'gIBSCBS'], $this->filhos($xpath, '//n:IBSCBS/n:valores/n:trib'));
        $this->assertSame(0, $xpath->query('//n:vServMoeda')->length);
        $this->assertSame([], SchemaValidator::errors($this->xml($std), 'DPS', '1.02'));
    }

    #[Test]
    #[DataProvider('gruposRemovidos')]
    public function recusaGrupoQueNaoExisteMaisEmVezDeDescartar(callable $informa, string $nome): void
    {
        $std = $this->std();
        $informa($std->infDPS);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($nome);

        $this->xml($std);
    }

    /** @return array<string, array{callable, string}> */
    public static function gruposRemovidos(): array
    {
        return [
            'gReeRepRes' => [static function (stdClass $inf): void { $inf->IBSCBS->valores->gReeRepRes = (object) ['documentos' => []]; }, 'gReeRepRes'],
            'imovel'     => [static function (stdClass $inf): void { $inf->IBSCBS->imovel = (object) ['cCIB' => '12345678']; }, 'imovel'],
            'nDI'        => [static function (stdClass $inf): void { $inf->serv->comExt = (object) ['nDI' => '1']; }, 'nDUIMP'],
            'nRE'        => [static function (stdClass $inf): void { $inf->serv->comExt = (object) ['nRE' => '1']; }, 'nDUE'],
        ];
    }

    #[Test]
    public function oEnvioEscolheOXsdPelaVersaoDoXml(): void
    {
        $tools = new ToolsSpy();
        $tools->enviaDps($this->xml($this->std()));
        $this->assertTrue($tools->transmitiu);

        // XML na estrutura 1.01 rotulado como 1.02: barrado antes de assinar.
        $rotulado = str_replace('versao="1.01"', 'versao="1.02"', $this->xml($this->std('1.01')));
        $tools    = new ToolsSpy();

        try {
            $tools->enviaDps($rotulado);
            $this->fail('Deveria recusar a estrutura 1.01 com versao 1.02.');
        } catch (SchemaValidationException) {
            $this->assertFalse($tools->assinou);
        }
    }

    #[Test]
    public function oCancelamentoValidaNoXsd102(): void
    {
        $std            = new stdClass();
        $std->version   = '1.02';
        $std->infPedReg = (object) [
            'tpAmb'     => '2', 'verAplic' => '1.00', 'dhEvento' => '2026-12-20T10:00:00-03:00',
            'CNPJAutor' => '11222333000181', 'chNFSe' => str_repeat('1', 50),
            'e101101'   => (object) ['cMotivo' => '1', 'xMotivo' => 'Erro na emissao da nota'],
        ];

        $xml = (new Dps())->renderEvento($std);

        $this->assertFileExists(SchemaValidator::schemaPath('pedRegEvento', '1.02'));
        $this->assertSame([], SchemaValidator::errors($xml, 'pedRegEvento', '1.02'));
    }

    #[Test]
    public function oDanfseLeOsCamposNosLugaresNovos(): void
    {
        $std                          = $this->std();
        $std->infDPS->IBSCBS->indDest = '1';
        $std->infDPS->IBSCBS->dest    = $this->dest();

        $dps  = trim(preg_replace('/<\?xml.*?\?>/', '', $this->xml($std)));
        $nfse = file_get_contents(__DIR__ . '/Fixtures/nfse_autorizada_uberlandia.xml');
        $nfse = preg_replace('/<DPS .*<\/DPS>/s', $dps, $nfse);

        $dados = (new Danfse($nfse))->dadosDaNota();

        $this->assertSame('000', $dados['ibsCbs']['cst']);
        $this->assertSame('000001', $dados['ibsCbs']['classificacao_tributaria']);
        $this->assertSame('DESTINATARIO', $dados['destinatario']['razao_social']);
        $this->assertSame('0', $dados['infNfse']['finalidade']);
    }

    private function xml(stdClass $std): string
    {
        return (new Dps($std))->render();
    }

    private function xpath(stdClass $std): DOMXPath
    {
        $dom = new DOMDocument();
        $dom->loadXML($this->xml($std));

        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('n', self::NS);

        return $xpath;
    }

    /** @return list<string> */
    private function filhos(DOMXPath $xpath, string $pai): array
    {
        return array_map(static fn ($no) => $no->localName, iterator_to_array($xpath->query($pai . '/*'), false));
    }

    private function dest(): stdClass
    {
        return (object) [
            'CNPJ'  => '11222333000181',
            'xNome' => 'DESTINATARIO',
            'end'   => (object) [
                'endNac' => (object) ['cMun' => '3170206', 'CEP' => '38400000'],
                'xLgr'   => 'RUA', 'nro' => '1', 'xBairro' => 'BAIRRO',
            ],
            'email' => 'destinatario@exemplo.com.br',
        ];
    }

    private function std(?string $versao = '1.02'): stdClass
    {
        $std = new stdClass();

        if (null !== $versao) {
            $std->version = $versao;
        }

        $std->infDPS = (object) [
            'tpAmb'   => '2', 'dhEmi' => '2026-12-20T10:00:00-03:00', 'verAplic' => '1.00', 'serie' => '1',
            'nDPS'    => '1', 'dCompet' => '2026-12-20', 'tpEmit' => '1', 'cLocEmi' => '3170206',
            'prest'   => (object) ['CNPJ' => '11222333000181', 'regTrib' => (object) ['opSimpNac' => '1', 'regEspTrib' => '0']],
            'toma'    => (object) ['CPF' => '12345678909', 'xNome' => 'TOMADOR DE EXEMPLO'],
            'serv'    => (object) [
                'locPrest' => (object) ['cLocPrestacao' => '3170206'],
                'cServ'    => (object) ['cTribNac' => '010301', 'xDescServ' => 'Mensalidade', 'cNBS' => '122051200'],
            ],
            'valores' => (object) [
                'vServPrest' => (object) ['vServ' => '50.00'],
                'trib'       => (object) [
                    'tribMun' => (object) ['tribISSQN' => '1', 'tpRetISSQN' => '1'],
                    'totTrib' => (object) ['indTotTrib' => '0'],
                ],
            ],
            'IBSCBS'  => (object) [
                'finNFSe' => '0', 'indFinal' => '0', 'cIndOp' => '030101', 'indDest' => '0',
                'valores' => (object) ['trib' => (object) ['gIBSCBS' => (object) ['CST' => '000', 'cClassTrib' => '000001']]],
            ],
        ];

        return $std;
    }
}
