const runningRouteUrl = "https://onthegomap.com/?m=r&u=km&w[]=Routes+may+not+be+suitable+for+public+use.&c[]=Route+data+%C2%A92026+On+The+Go+Map,+OpenStreetMap+Contributors&d=5651&f=e277c55054&n=1&dm=1&context=share&r2=lcxg1o_fmKJ8n1MPv15261LAF4H0T7NJDJ5930LAh4u1n1Mb3e1H8d2UX1EH6Z1CL8F4F0F0P5b1FX1FZ6x295RFX1JVNx1l1b1Pn1Pz1Hx5r1f1B~2Pj2JN77UT_3h1k4Be13Ib1o57c11ERw35Mf1o3Vo2Ho1Hu1BY17Q9U16f1Y4Ni202Bi15Q9Y35s25u10I1c19c51K1c11M3i1V_CCQ6CGG66A2s1Em1Ey2UO8Y1Cu4y1i4u1E4W4m1QAi4s1a1E82u2a1E6q3g1Q6I2Q2s15c15K3w17c6No17e2Jq3l1a1JSFMDe1TW1LW3l2u6v5g1Z18Z1275FLt1X1x21LTl2z1~47HPb2Fb15BFV5F5FRf2t3p9PZ2b1z27N137Hv3XAX1l2z1x4X1t2Ff17L40E5Y1Bg2TI5s4z1i4t1y3p1Y1DY1DA38G0A4A08041O9QJQHC6AKm1W1DI7O9";
const walkingRouteUrl = "https://onthegomap.com/?m=r&u=km&w[]=Routes+may+not+be+suitable+for+public+use.&c[]=Route+data+%c2%a92026+On+The+Go+Map,+OpenStreetMap+Contributors&d=2461&f=d4ebd71099&n=1&dm=1&context=share&r2=rZxg1kzfmKj3i1n1MLA01Pt1F4H0T7NJDJ59PAL8r3m1t4_1H8d2UX1EH60201Z1CL8F4F010D0P5b1FX1Fj1Lr4b2b1LX1JVNx1l1b1Pj1P30v7d2f1Bf2JZ3PJ5314H2112Q8e2K40g1CY3Se5k1w1GS8MCUIQIW1Mm1c1ECg1Oc1Mo1OW1Gs2e1a2UW1EI6C0A180W1BY1DI5E5K5g2TI5s1LW3d1i4t121y4~1Y1DEKAi19Sb1g1Kq124o1Li3h1";

const previews = (route: '5k' | '2k') => ({
    preview: `/assets/rute-layout-${route}-1280.webp`,
    srcSet: [800, 1280, 1920, 2560].map(width => `/assets/rute-layout-${route}-${width}.webp ${width}w`).join(', '),
});

export const eventRoutes = {
    "5k": { label: "HAKORDIA BEDAS RUN 5K", distance: "± 5km", image: "/assets/rute-layout-5k.webp", ...previews("5k"), url: runningRouteUrl },
    "2k": { label: "INCLUSIVE WALK 2K & INTEGRITY PARADE", distance: "± 2km", image: "/assets/rute-layout-2k.webp", ...previews("2k"), url: walkingRouteUrl },
} as const;
